<?php

// Declare the HTTP Controller namespace for centralized soft-deleted record management.
namespace App\Http\Controllers;

// Import User model to populate the "Deleted By" filter dropdown in the archives view.
use App\Models\User;
// Import ArchiveService, which aggregates trashed models, metrics, details, restore, and force-delete logic.
use App\Services\ArchiveService;
// Import JsonResponse return type for the AJAX record-details endpoint.
use Illuminate\Http\JsonResponse;
// Import RedirectResponse return type for restore and force-delete actions.
use Illuminate\Http\RedirectResponse;
// Import Request for reading query filters and authenticated user state.
use Illuminate\Http\Request;
// Import View return type for rendering the archives index Blade template.
use Illuminate\View\View;

/**
 * Controller for the Centralized Archived Records hub (Admin Only).
 *
 * Connected to routes/web.php under the `role:administrator,barangay_captain` group
 * (`archived-records.index`, `archived-records.show`, `archived-records.restore`,
 * and `archived-records.force-delete`), delegating domain work to ArchiveService and
 * rendering `resources/views/tracking-and-reporting/archived-records/index.blade.php`.
 */
class ArchivedRecordController extends Controller
{
    /**
     * Ensure only authorized administrators can access archived records.
     *
     * Acts as defense-in-depth alongside route middleware by verifying User::isAdmin().
     */
    protected function authorizeAdmin(Request $request): void
    {
        // Retrieve the authenticated user from the incoming request.
        $user = $request->user();
        // Abort with HTTP 403 if the user is unauthenticated or not an administrator.
        if (!$user || !$user->isAdmin()) {
            abort(403, 'Unauthorized action. Archived records are restricted to administrators.');
        }
    }

    /**
     * Display a centralized list of archived records across applicable modules.
     *
     * Handles GET /archived-records (route: archived-records.index).
     */
    public function index(Request $request): View
    {
        // Verify administrator authorization before querying archived records.
        $this->authorizeAdmin($request);

        // Collect active query string filters with safe defaults for ArchiveService.
        $filters = [
            'module'      => $request->get('module', 'all'),
            'search'      => $request->get('search', ''),
            'deleted_by'  => $request->get('deleted_by', null),
            'date_filter' => $request->get('date_filter', 'all'),
            'date_from'   => $request->get('date_from', null),
            'date_to'     => $request->get('date_to', null),
        ];

        // Fetch paginated soft-deleted records across registered modules (15 items per page).
        $records = ArchiveService::getArchivedRecords($filters, 15);
        // Fetch summary KPI counts (e.g., total archived, per-module breakdowns) for the view header.
        $metrics = ArchiveService::getMetrics();
        // Retrieve and alphabetically sort module definitions from ArchiveService::registry() for filter options.
        $modules = collect(ArchiveService::registry())->sortBy('label')->all();
        // Load all users ordered by name to populate the "Deleted By" filter selector.
        $users = User::orderBy('name')->get();

        // Render the archived records Blade view with paginated records, metrics, modules, users, and filters.
        return view('tracking-and-reporting.archived-records.index', compact(
            'records',
            'metrics',
            'modules',
            'users',
            'filters'
        ));
    }

    /**
     * Fetch archived record details for the modal view via AJAX.
     *
     * Handles GET /archived-records/{module}/{id} (route: archived-records.show).
     */
    public function show(Request $request, string $module, string|int $id): JsonResponse
    {
        // Verify administrator authorization before exposing archived record details.
        $this->authorizeAdmin($request);

        try {
            // Ask ArchiveService to resolve the trashed model by module key and ID and format its details.
            $details = ArchiveService::getRecordDetails($module, $id);
            // Return structured JSON consumed by the frontend inspection modal.
            return response()->json([
                'success' => true,
                'data'    => $details,
            ]);
        } catch (\Exception $e) {
            // Return HTTP 404 JSON payload when the module key is invalid or the trashed record is not found.
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 404);
        }
    }

    /**
     * Restore an archived record to its original module.
     *
     * Handles POST /archived-records/{module}/{id}/restore (route: archived-records.restore).
     */
    public function restore(Request $request, string $module, string|int $id): RedirectResponse
    {
        // Verify administrator authorization prior to restoring soft-deleted data.
        $this->authorizeAdmin($request);

        try {
            // Restore the soft-deleted record (and related metadata) through ArchiveService.
            $record = ArchiveService::restore($module, $id);
            // Derive a human-readable identifier (asset code, work order number, name, or #ID) for the flash banner.
            $identifier = $record->code ?? $record->work_order_number ?? $record->name ?? "#{$record->id}";

            // Redirect back to the archive index preserving current query filters with a success notice.
            return redirect()->route('archived-records.index', $request->query())
                ->with('success', "Record [{$identifier}] successfully restored to its active module with relationships intact.");
        } catch (\Exception $e) {
            // Redirect back preserving filters and surfacing the failure reason.
            return redirect()->route('archived-records.index', $request->query())
                ->with('error', "Failed to restore record: {$e->getMessage()}");
        }
    }

    /**
     * Permanently remove an archived record with strict safety enforcement.
     *
     * Handles DELETE /archived-records/{module}/{id}/force-delete (route: archived-records.force-delete).
     */
    public function forceDelete(Request $request, string $module, string|int $id): RedirectResponse
    {
        // Verify administrator authorization before irreversible deletion.
        $this->authorizeAdmin($request);

        try {
            // Execute referential integrity checks, permanent deletion, and audit logging via ArchiveService.
            ArchiveService::forceDelete($module, $id);

            // Redirect back preserving active filters and confirming permanent removal.
            return redirect()->route('archived-records.index', $request->query())
                ->with('success', 'Record permanently deleted from archives. Audit log updated.');
        } catch (\DomainException $e) {
            // Surface business/referential-integrity guard errors cleanly without a generic prefix.
            return redirect()->route('archived-records.index', $request->query())
                ->with('error', $e->getMessage());
        } catch (\Exception $e) {
            // Surface unexpected exceptions during permanent deletion with context.
            return redirect()->route('archived-records.index', $request->query())
                ->with('error', "Could not permanently delete record: {$e->getMessage()}");
        }
    }
}

