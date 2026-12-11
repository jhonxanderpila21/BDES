<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AssetHistoryController extends Controller
{
    /**
     * Display a searchable, filterable log of system audit history.
     */
    public function index(Request $request)
    {
        $currentUser = $request->user();
        $isAdmin = $currentUser && $currentUser->isAdmin();
        $isViewer = $currentUser && ($currentUser->isViewer() || $currentUser->hasRole('viewer', 'staff'));

        // Administrators view the complete system audit history.
        // Maintenance/Inventory Personnel and Barangay Staff view permitted equipment operational activities only.
        $query = AuditLog::with(['user', 'auditable'])
            ->visibleTo($currentUser)
            ->latest('id');

        if ($userIds = $this->filterValues($request, 'user_id')) {
            $query->whereIn('user_id', $userIds);
        }

        if ($request->input('filter') === 'active_actors') {
            $latestIdsPerActor = AuditLog::query()
                ->visibleTo($currentUser)
                ->whereNotNull('user_id')
                ->selectRaw('MAX(id) as max_id')
                ->groupBy('user_id')
                ->pluck('max_id');
            $query->whereIn('id', $latestIdsPerActor);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                  ->orWhere('event', 'like', "%{$search}%")
                  ->orWhere('auditable_type', 'like', "%{$search}%")
                  ->orWhereHas('user', function ($uQ) use ($search) {
                      $uQ->where('name', 'like', "%{$search}%")
                         ->orWhere('phone_number', 'like', "%{$search}%");
                  });
            });
        }

        if ($events = $this->filterValues($request, 'event')) {
            if (!$isAdmin) {
                $events = array_values(array_diff(
                    array_map('strtolower', $events),
                    AuditLog::RESTRICTED_EVENTS
                ));
                if (empty($events)) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->whereIn('event', $events);
                }
            } else {
                $query->whereIn('event', $events);
            }
        }

        if ($types = $this->filterValues($request, 'auditable_type')) {
            $mappedTypes = array_map(fn ($t) => str_contains($t, '\\') ? $t : 'App\\Models\\' . $t, $types);
            $query->whereIn('auditable_type', $mappedTypes);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $logs = $query->paginate(20)->withQueryString();

        // Metrics reflect only records visible to the current user's role
        $metricsBase = AuditLog::query()->visibleTo($currentUser);

        $metrics = [
            'total_logs'     => (clone $metricsBase)->count(),
            'today_logs'     => (clone $metricsBase)->whereDate('created_at', today())->count(),
            'status_changes' => (clone $metricsBase)->where('event', 'status_changed')->count(),
            'active_actors'  => (clone $metricsBase)->whereNotNull('user_id')->distinct('user_id')->count('user_id'),
        ];

        if ($isAdmin) {
            $users = User::whereNotIn('role', ['viewer', 'staff'])->orderBy('name')->get();
        } else {
            $actorIds = (clone $metricsBase)->whereNotNull('user_id')->distinct()->pluck('user_id');
            $users = User::whereIn('id', $actorIds)->whereNotIn('role', ['viewer', 'staff'])->orderBy('name')->get();
        }

        return view('tracking-and-reporting.asset-history.index', compact('logs', 'metrics', 'users', 'isAdmin', 'isViewer'));
    }

    /**
     * Export filtered audit history to CSV.
     */
    public function export(Request $request): StreamedResponse
    {
        $currentUser = $request->user();
        if (!$currentUser || $currentUser->isViewer() || $currentUser->hasRole('viewer', 'staff')) {
            abort(403, 'Unauthorized. Staff members are not authorized to export audit logs.');
        }

        $isAdmin = $currentUser && $currentUser->isAdmin();

        $query = AuditLog::with(['user', 'auditable'])
            ->visibleTo($currentUser)
            ->latest('id');

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                  ->orWhere('event', 'like', "%{$search}%")
                  ->orWhere('auditable_type', 'like', "%{$search}%");
            });
        }

        if ($request->filled('event')) {
            $event = strtolower((string) $request->event);
            if (!$isAdmin && in_array($event, AuditLog::RESTRICTED_EVENTS, true)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('event', $request->event);
            }
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $prefix = $isAdmin ? 'audit_history_system_' : 'audit_history_equipment_';
        $filename = $prefix . now()->format('Ymd_His') . '.csv';

        $response = new StreamedResponse(function () use ($query, $currentUser, $isAdmin) {
            $handle = fopen('php://output', 'w');
            fputs($handle, "\xEF\xBB\xBF");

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

            $restrictedFlip = array_flip(AuditLog::RESTRICTED_VALUE_KEYS);

            $query->chunk(200, function ($chunk) use ($handle, $currentUser, $isAdmin, $restrictedFlip) {
                foreach ($chunk as $log) {
                    if (!$log->isVisibleTo($currentUser)) {
                        continue;
                    }

                    $targetRef = 'N/A';
                    if ($log->auditable) {
                        $targetRef = $log->auditable->code ?? $log->auditable->name ?? '#' . $log->auditable_id;
                    }

                    $oldValues = is_array($log->old_values) ? $log->old_values : null;
                    $newValues = is_array($log->new_values) ? $log->new_values : null;
                    if (!$isAdmin) {
                        if ($oldValues) {
                            $oldValues = array_diff_key($oldValues, $restrictedFlip);
                        }
                        if ($newValues) {
                            $newValues = array_diff_key($newValues, $restrictedFlip);
                        }
                    }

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

            fclose($handle);
        });

        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');

        return $response;
    }
}

