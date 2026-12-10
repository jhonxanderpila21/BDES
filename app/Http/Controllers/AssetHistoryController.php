<?php

// Declare the root HTTP controllers namespace mapped in routes/web.php.
namespace App\Http\Controllers;

// Import AuditLog model (app/Models/AuditLog.php) containing visibility scopes and restricted event/field constants.
use App\Models\AuditLog;
// Import User model (app/Models/User.php) to populate the actor filter dropdown.
use App\Models\User;
// Import Request to read filter criteria, date ranges, and the authenticated user.
use Illuminate\Http\Request;
// Import StreamedResponse to stream audit history CSV exports in chunks.
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Provides role-scoped viewing, filtering, and CSV export of system and equipment audit logs.
 * Connected to `asset-history.index` and `asset-history.export` routes in routes/web.php, AuditLog model, and resources/views/tracking-and-reporting/asset-history/index.blade.php.
 */
class AssetHistoryController extends Controller
{
    /**
     * Display a searchable, filterable log of system audit history.
     * Invoked by GET /asset-history (`asset-history.index` in routes/web.php).
     */
    public function index(Request $request)
    {
        // Identify the authenticated user and determine role-based visibility flags.
        $currentUser = $request->user();
        $isAdmin = $currentUser && $currentUser->isAdmin();
        $isViewer = $currentUser && ($currentUser->isViewer() || $currentUser->hasRole('viewer', 'staff'));

        // Administrators view the complete system audit history.
        // Maintenance/Inventory Personnel and Barangay Staff view permitted equipment operational activities only.
        $query = AuditLog::with(['user', 'auditable'])
            ->visibleTo($currentUser) // Applies AuditLog::scopeVisibleTo() to enforce role-based log access.
            ->latest('id'); // Show newest audit events first.

        // Filter by one or more acting user IDs via Controller::filterValues().
        if ($userIds = $this->filterValues($request, 'user_id')) {
            $query->whereIn('user_id', $userIds);
        }

        // Special KPI shortcut filter: show only the single most recent audit entry per distinct user actor.
        if ($request->input('filter') === 'active_actors') {
            $latestIdsPerActor = AuditLog::query()
                ->visibleTo($currentUser)
                ->whereNotNull('user_id')
                ->selectRaw('MAX(id) as max_id')
                ->groupBy('user_id')
                ->pluck('max_id');
            $query->whereIn('id', $latestIdsPerActor);
        }

        // Full-text LIKE search across description, event name, model class, and actor name/email.
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                  ->orWhere('event', 'like', "%{$search}%")
                  ->orWhere('auditable_type', 'like', "%{$search}%")
                  ->orWhereHas('user', function ($uQ) use ($search) {
                      $uQ->where('name', 'like', "%{$search}%")
                         ->orWhere('email', 'like', "%{$search}%");
                  });
            });
        }

        // Filter by event types while preventing non-admins from querying restricted security/admin events.
        if ($events = $this->filterValues($request, 'event')) {
            if (!$isAdmin) {
                // Remove any AuditLog::RESTRICTED_EVENTS from non-admin filter selections.
                $events = array_values(array_diff(
                    array_map('strtolower', $events),
                    AuditLog::RESTRICTED_EVENTS
                ));
                // Force an empty result set if only restricted events were requested.
                if (empty($events)) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->whereIn('event', $events);
                }
            } else {
                // Admins may filter across all event types without restriction.
                $query->whereIn('event', $events);
            }
        }

        // Filter by target model type, automatically qualifying short model names with the App\Models\ namespace.
        if ($types = $this->filterValues($request, 'auditable_type')) {
            $mappedTypes = array_map(fn ($t) => str_contains($t, '\\') ? $t : 'App\\Models\\' . $t, $types);
            $query->whereIn('auditable_type', $mappedTypes);
        }

        // Filter logs created on or after the start date.
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        // Filter logs created on or before the end date.
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        // Paginate 20 logs per page and preserve query parameters across pagination links.
        $logs = $query->paginate(20)->withQueryString();

        // Metrics reflect only records visible to the current user's role
        $metricsBase = AuditLog::query()->visibleTo($currentUser);

        // Compute summary KPI card totals using cloned base queries so conditions do not leak between counts.
        $metrics = [
            'total_logs'     => (clone $metricsBase)->count(), // Total visible audit records.
            'today_logs'     => (clone $metricsBase)->whereDate('created_at', today())->count(), // Visible entries logged today.
            'status_changes' => (clone $metricsBase)->where('event', 'status_changed')->count(), // Asset/operation status transitions.
            'active_actors'  => (clone $metricsBase)->whereNotNull('user_id')->distinct('user_id')->count('user_id'), // Distinct users who triggered visible events.
        ];

        // Admins see all users in the filter dropdown; non-admins only see actors present in their visible logs.
        if ($isAdmin) {
            $users = User::orderBy('name')->get();
        } else {
            $actorIds = (clone $metricsBase)->whereNotNull('user_id')->distinct()->pluck('user_id');
            $users = User::whereIn('id', $actorIds)->orderBy('name')->get();
        }

        // Render resources/views/tracking-and-reporting/asset-history/index.blade.php with logs, metrics, and role flags.
        return view('tracking-and-reporting.asset-history.index', compact('logs', 'metrics', 'users', 'isAdmin', 'isViewer'));
    }

    /**
     * Export filtered audit history to CSV.
     * Invoked by GET /asset-history/export (`asset-history.export` in routes/web.php).
     */
    public function export(Request $request): StreamedResponse
    {
        // Retrieve the authenticated user and block viewer/staff roles from exporting audit logs.
        $currentUser = $request->user();
        if (!$currentUser || $currentUser->isViewer() || $currentUser->hasRole('viewer', 'staff')) {
            abort(403, 'Unauthorized. Staff members are not authorized to export audit logs.');
        }

        // Determine whether the exporter has full administrator privileges.
        $isAdmin = $currentUser && $currentUser->isAdmin();

        // Build the base export query scoped to records visible to the exporting user.
        $query = AuditLog::with(['user', 'auditable'])
            ->visibleTo($currentUser)
            ->latest('id');

        // Apply optional actor filter.
        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        // Apply optional text search across description, event, and model type.
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                  ->orWhere('event', 'like', "%{$search}%")
                  ->orWhere('auditable_type', 'like', "%{$search}%");
            });
        }

        // Apply optional event filter while blocking non-admins from exporting restricted events.
        if ($request->filled('event')) {
            $event = strtolower((string) $request->event);
            if (!$isAdmin && in_array($event, AuditLog::RESTRICTED_EVENTS, true)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('event', $request->event);
            }
        }

        // Apply optional lower date bound.
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        // Apply optional upper date bound.
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        // Choose filename prefix based on admin vs equipment-scoped visibility.
        $prefix = $isAdmin ? 'audit_history_system_' : 'audit_history_equipment_';
        $filename = $prefix . now()->format('Ymd_His') . '.csv';

        // Stream the CSV in chunks to handle large audit tables safely.
        $response = new StreamedResponse(function () use ($query, $currentUser, $isAdmin) {
            // Open PHP output stream.
            $handle = fopen('php://output', 'w');
            // Write UTF-8 BOM so Microsoft Excel detects UTF-8 characters properly.
            fputs($handle, "\xEF\xBB\xBF");

            // Write CSV header columns.
            fputcsv($handle, [
                'Log ID',
                'Timestamp',
                'Performed By',
                'User Role',
                'Action / Event',
                'Target Type',
                'Target Reference',
                'Summary Description',
                'Previous Values',
                'New Values',
                'IP Address',
            ]);

            // Flip restricted attribute keys for fast array_diff_key redaction on non-admin exports.
            $restrictedFlip = array_flip(AuditLog::RESTRICTED_VALUE_KEYS);

            // Process records 200 rows at a time to keep memory usage bounded.
            $query->chunk(200, function ($chunk) use ($handle, $currentUser, $isAdmin, $restrictedFlip) {
                foreach ($chunk as $log) {
                    // Double-check per-record visibility via AuditLog::isVisibleTo().
                    if (!$log->isVisibleTo($currentUser)) {
                        continue;
                    }

                    // Derive a human-readable target reference (SKU code, name, or ID) if the related model still exists.
                    $targetRef = 'N/A';
                    if ($log->auditable) {
                        $targetRef = $log->auditable->code ?? $log->auditable->name ?? '#' . $log->auditable_id;
                    }

                    // Extract old/new attribute change arrays.
                    $oldValues = is_array($log->old_values) ? $log->old_values : null;
                    $newValues = is_array($log->new_values) ? $log->new_values : null;
                    // Redact sensitive keys (defined in AuditLog::RESTRICTED_VALUE_KEYS) for non-admin exports.
                    if (!$isAdmin) {
                        if ($oldValues) {
                            $oldValues = array_diff_key($oldValues, $restrictedFlip);
                        }
                        if ($newValues) {
                            $newValues = array_diff_key($newValues, $restrictedFlip);
                        }
                    }

                    // Emit the formatted CSV row.
                    fputcsv($handle, [
                        $log->id,
                        $log->created_at->format('Y-m-d H:i:s'),
                        $log->user?->name ?? 'System',
                        $log->user?->role ?? 'N/A',
                        strtoupper($log->event),
                        class_basename($log->auditable_type),
                        $targetRef,
                        $log->description,
                        !empty($oldValues) ? json_encode($oldValues) : '',
                        !empty($newValues) ? json_encode($newValues) : '',
                        $log->ip_address ?? 'N/A',
                    ]);
                }
            });

            // Close the output stream.
            fclose($handle);
        });

        // Set UTF-8 CSV content type and attachment download headers.
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');

        // Return the streamed download response.
        return $response;
    }
}

