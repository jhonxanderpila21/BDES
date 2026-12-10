<?php

// Declare the controller namespace under App\Http\Controllers
namespace App\Http\Controllers;

// Import Form Request validators, models, services, Carbon, and Request
use App\Http\Requests\StoreMaintenanceScheduleRequest;
use App\Http\Requests\UpdateMaintenanceScheduleRequest;
use App\Models\Asset;
use App\Models\MaintenanceSchedule;
use App\Services\MaintenanceScheduleService;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Controller for Preventive Maintenance Schedules (routes/web.php: maintenance-schedules.*).
 * Delegates index display to MaintenanceController and handles schedule creation, updates, completion, and deletion.
 */
class MaintenanceScheduleController extends Controller
{
    /**
     * Display a listing of the resource.
     * Delegates GET /maintenance-schedules (route 'maintenance-schedules.index') to MaintenanceController::index().
     */
    public function index(Request $request)
    {
        // Merge tab=schedules so MaintenanceController renders the unified Maintenance Hub view
        return app(MaintenanceController::class)->index($request->merge(['tab' => 'schedules']));
    }

    /**
     * Store a newly created resource in storage.
     * Handles POST /maintenance-schedules (route 'maintenance-schedules.store') using StoreMaintenanceScheduleRequest for authorization & validation.
     */
    public function store(StoreMaintenanceScheduleRequest $request)
    {
        // Retrieve validated fields from StoreMaintenanceScheduleRequest
        $validated = $request->validated();
        
        // Look up the target Asset with its type relation to auto-populate the denormalized asset_type label
        $asset = Asset::with('type')->findOrFail($validated['asset_id']);
        $validated['asset_type'] = $asset->type->name ?? 'Unknown';

        // Exclude uploaded receipt fields before creating the MaintenanceSchedule record
        unset($validated['receipts'], $validated['receipt_reference_number']);
        // Create the preventive maintenance schedule in storage
        $schedule = MaintenanceSchedule::create($validated);
        // Attach any supporting receipt files or reference numbers via ReceiptService
        \App\Services\ReceiptService::attachFromRequest($schedule, $request);

        // Redirect back to the schedules listing with a confirmation banner
        return redirect()->route('maintenance-schedules.index')
            ->with('success', 'Preventive maintenance schedule successfully created!');
    }

    /**
     * Update the specified resource in storage.
     * Handles PUT/PATCH /maintenance-schedules/{maintenance_schedule} (route 'maintenance-schedules.update').
     */
    public function update(UpdateMaintenanceScheduleRequest $request, MaintenanceSchedule $maintenanceSchedule)
    {
        // Retrieve validated fields from UpdateMaintenanceScheduleRequest
        $validated = $request->validated();

        // Refresh the denormalized asset_type string in case asset_id changed
        $asset = Asset::with('type')->findOrFail($validated['asset_id']);
        $validated['asset_type'] = $asset->type->name ?? 'Unknown';

        // Update the schedule model in the database
        $maintenanceSchedule->update($validated);

        // Redirect back to the schedules listing with a success message
        return redirect()->route('maintenance-schedules.index')
            ->with('success', 'Preventive maintenance schedule successfully updated!');
    }

    /**
     * Authorize schedule modifications.
     * Ensures only administrators or operational officers (inventory, maintenance, BDRRMC) can delete or complete schedules.
     */
    protected function authorizeEditor(Request $request): void
    {
        // Retrieve the authenticated user and verify role permissions
        $user = $request->user();
        if (!$user || $user->isViewer() || $user->hasRole('viewer', 'staff') || (!$user->isAdmin() && !$user->hasRole('inventory_officer', 'maintenance_officer', 'bdrrmc_officer'))) {
            abort(403, 'Unauthorized. Schedule management requires Inventory & Maintenance or Administrator permissions.');
        }
    }

    /**
     * Display the specified maintenance schedule details (accessible for staff).
     * Returns JSON for modal previews or redirects back to the index for browser navigation.
     */
    public function show(Request $request, MaintenanceSchedule $maintenanceSchedule)
    {
        // Eager-load the asset's type and category along with attached receipts
        $maintenanceSchedule->load(['asset.type', 'asset.category', 'receipts']);

        // Serve JSON payload for modal AJAX inspections
        if ($request->wantsJson()) {
            return response()->json($maintenanceSchedule);
        }

        // Redirect regular HTTP requests back to the schedules index
        return redirect()->route('maintenance-schedules.index');
    }

    /**
     * Remove the specified resource from storage.
     * Handles DELETE /maintenance-schedules/{maintenance_schedule} (route 'maintenance-schedules.destroy').
     */
    public function destroy(Request $request, MaintenanceSchedule $maintenanceSchedule)
    {
        // Enforce role authorization before deleting the schedule
        $this->authorizeEditor($request);

        // Delete the preventive maintenance schedule record
        $maintenanceSchedule->delete();

        // Redirect back with a confirmation flash banner
        return redirect()->route('maintenance-schedules.index')
            ->with('success', 'Preventive maintenance schedule successfully deleted!');
    }

    /**
     * Mark the maintenance schedule as completed.
     * Handles POST /maintenance-schedules/{maintenance_schedule}/complete (route 'maintenance-schedules.complete').
     */
    public function complete(Request $request, MaintenanceSchedule $maintenanceSchedule)
    {
        // Enforce role authorization before completing the scheduled task
        $this->authorizeEditor($request);

        // Sanitize technician name, notes, and formatted cost string before validation
        $input = $request->all();
        if (isset($input['technician'])) {
            $input['technician'] = strip_tags(trim($input['technician']));
        }
        // Default technician to the authenticated user's name if left blank
        if (empty($input['technician'])) {
            $input['technician'] = auth()->user()?->name;
        }
        if (isset($input['notes'])) {
            $input['notes'] = strip_tags(trim($input['notes']));
        }
        // Strip currency symbols/commas/spaces from cost input before numeric validation
        if (isset($input['cost']) && is_string($input['cost'])) {
            $input['cost'] = trim(str_replace([',', 'â‚±', '$', 'PHP', ' '], '', $input['cost']));
            if ($input['cost'] === '') {
                $input['cost'] = null;
            }
        }
        // Merge sanitized values back into the Request instance
        $request->merge($input);

        // Validate completion date (not in the future), technician, non-negative cost, and notes
        $validated = $request->validate([
            'completion_date' => 'required|date|before_or_equal:today',
            'technician'      => 'nullable|string|max:255',
            'cost'            => 'nullable|numeric|min:0',
            'notes'           => 'nullable|string',
        ], [
            'completion_date.before_or_equal' => 'The completion date cannot be set in the future.',
        ]);

        // Call MaintenanceSchedule::markAsCompleted() to record the completed log, advance next_due_date, and refresh status
        $maintenanceSchedule->markAsCompleted(
            Carbon::parse($validated['completion_date']),
            $validated['technician'] ?? auth()->user()?->name,
            $validated['notes'] ?? null,
            isset($validated['cost']) && $validated['cost'] !== null ? (float) $validated['cost'] : null
        );

        // Redirect back to the schedules index with a task-specific confirmation message
        return redirect()->route('maintenance-schedules.index')
            ->with('success', "Maintenance task '{$maintenanceSchedule->maintenance_task}' marked as completed.");
    }
}
