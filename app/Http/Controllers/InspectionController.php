<?php

// Declare the controller namespace under App\Http\Controllers
namespace App\Http\Controllers;

// Import Inspection and Asset models (Asset is referenced via validation/relations)
use App\Models\Inspection;
use App\Models\Asset;
// Import Request for handling HTTP inputs and AJAX/JSON detection
use Illuminate\Http\Request;

/**
 * Resource controller for Equipment Inspections (routes/web.php: Route::resource('inspection', InspectionController::class)).
 * UI listing is unified inside MaintenanceController's 'inspections' tab, while CRUD actions persist Inspection records and receipts.
 */
class InspectionController extends Controller
{
    /**
     * Display the inspections list by delegating to MaintenanceController::index with tab=inspections.
     * Handles GET /inspection (route 'inspection.index').
     */
    public function index(Request $request)
    {
        // Merge tab=inspections into the request and render the Maintenance Hub view on the Inspections tab
        return app(MaintenanceController::class)->index($request->merge(['tab' => 'inspections']));
    }

    /**
     * Verify that the authenticated user is permitted to create, edit, or delete inspections.
     * Blocks unauthenticated users, viewers, and general 'staff' role users with HTTP 403.
     */
    protected function authorizeInspector(Request $request): void
    {
        // Retrieve the current authenticated user from the request
        $user = $request->user();
        // Reject guests, read-only viewers, and barangay staff from mutating inspection records
        if (!$user || $user->isViewer() || $user->hasRole('viewer', 'staff')) {
            abort(403, 'Unauthorized. Physical inspection and equipment servicing requires Inventory & Maintenance or Administrator permissions.');
        }
    }

    /**
     * Show form to create an inspection (restricted for staff).
     * Creation uses modals on the Maintenance Hub view, so direct GET /inspection/create redirects there.
     */
    public function create(Request $request)
    {
        // Enforce inspector authorization before redirecting
        $this->authorizeInspector($request);
        // Redirect to the Inspections tab in MaintenanceController::index
        return redirect()->route('maintenance.index', ['tab' => 'inspections']);
    }

    /**
     * Display the specified inspection details (accessible for staff).
     * Returns JSON for modal/AJAX inspection viewers, or redirects back to the Inspections tab for full-page requests.
     */
    public function show(Request $request, Inspection $inspection)
    {
        // Eager-load the inspected asset's category and any uploaded supporting receipt documents
        $inspection->load(['asset.category', 'receipts']);

        // Return full JSON payload when requested by frontend modal/AJAX calls
        if ($request->wantsJson()) {
            return response()->json($inspection);
        }

        // Redirect standard browser navigation to the unified Inspections tab
        return redirect()->route('maintenance.index', ['tab' => 'inspections']);
    }

    /**
     * Show form to edit an inspection (restricted for staff).
     * Editing occurs via modal on the Maintenance Hub view, so direct GET /inspection/{id}/edit redirects there.
     */
    public function edit(Request $request, Inspection $inspection)
    {
        // Enforce inspector authorization before redirecting
        $this->authorizeInspector($request);
        // Redirect to the Inspections tab in MaintenanceController::index
        return redirect()->route('maintenance.index', ['tab' => 'inspections']);
    }

    /**
     * Persist a newly recorded equipment inspection and attach any uploaded receipt/proof files.
     * Handles POST /inspection (route 'inspection.store').
     */
    public function store(Request $request)
    {
        // Ensure only authorized maintenance/inventory/admin users can create inspections
        $this->authorizeInspector($request);

        // Copy request inputs so text fields and defaults can be sanitized before validation
        $input = $request->all();
        // Strip HTML tags and trim whitespace from inspector name if provided
        if (isset($input['inspector'])) {
            $input['inspector'] = strip_tags(trim($input['inspector']));
        }
        // Default the inspector field to the authenticated user's name when omitted or blank
        if (empty($input['inspector'])) {
            $input['inspector'] = auth()->user()?->name;
        }
        // Strip HTML tags and trim whitespace from inspection findings notes
        if (isset($input['findings'])) {
            $input['findings'] = strip_tags(trim($input['findings']));
        }
        // Default inspection status to 'completed' if not explicitly selected
        if (empty($input['status'])) {
            $input['status'] = 'completed';
        }
        // Merge sanitized values back into the Request instance
        $request->merge($input);

        // Combine inspection validation rules with shared ReceiptService file/reference validation rules
        $rules = array_merge([
            'asset_id'        => 'required|exists:assets,id',
            'inspector'       => 'nullable|string|max:255',
            'inspection_date' => 'required|date',
            'result'          => 'required|in:passed,failed,conditional_pass',
            'findings'        => 'nullable|string',
            'next_due_date'   => 'nullable|date|after_or_equal:inspection_date',
            'status'          => 'required|in:scheduled,completed,overdue',
        ], \App\Services\ReceiptService::rules());

        // Combine custom date error messaging with shared ReceiptService validation messages
        $messages = array_merge([
            'next_due_date.after_or_equal' => 'The next due date must be on or after the current inspection date.',
        ], \App\Services\ReceiptService::messages());

        // Validate the request payload and extract validated fields
        $validated = $request->validate($rules, $messages);
        // Remove non-column receipt inputs before mass-assigning onto the Inspection model
        unset($validated['receipts'], $validated['receipt_reference_number']);

        // Create the Inspection record in the database
        $inspection = Inspection::create($validated);
        // Persist any uploaded supporting receipts/photos polymorphically via ReceiptService
        \App\Services\ReceiptService::attachFromRequest($inspection, $request);

        // Redirect back to the Inspections tab with a flash success message
        return redirect()->route('maintenance.index', ['tab' => 'inspections'])
            ->with('success', 'Inspection record successfully created with supporting documents!');
    }

    /**
     * Update an existing inspection record.
     * Handles PUT/PATCH /inspection/{inspection} (route 'inspection.update').
     */
    public function update(Request $request, Inspection $inspection)
    {
        // Enforce inspector authorization before updating
        $this->authorizeInspector($request);

        // Copy request inputs to sanitize inspector and findings text
        $input = $request->all();
        if (isset($input['inspector'])) {
            $input['inspector'] = strip_tags(trim($input['inspector']));
        }
        // Fall back to current user's name if inspector was cleared
        if (empty($input['inspector'])) {
            $input['inspector'] = auth()->user()?->name;
        }
        if (isset($input['findings'])) {
            $input['findings'] = strip_tags(trim($input['findings']));
        }
        // Merge sanitized inputs back into the Request
        $request->merge($input);

        // Validate updated inspection fields and ensure next_due_date is not earlier than inspection_date
        $validated = $request->validate([
            'asset_id'        => 'required|exists:assets,id',
            'inspector'       => 'nullable|string|max:255',
            'inspection_date' => 'required|date',
            'result'          => 'required|in:passed,failed,conditional_pass',
            'findings'        => 'nullable|string',
            'next_due_date'   => 'nullable|date|after_or_equal:inspection_date',
            'status'          => 'required|in:scheduled,completed,overdue',
        ], [
            'next_due_date.after_or_equal' => 'The next due date must be on or after the current inspection date.',
        ]);

        // Persist the validated changes to the Inspection model
        $inspection->update($validated);

        // Redirect back to the Inspections tab with confirmation feedback
        return redirect()->route('maintenance.index', ['tab' => 'inspections'])
            ->with('success', 'Inspection record successfully updated!');
    }

    /**
     * Delete (or soft-delete) the specified inspection record.
     * Handles DELETE /inspection/{inspection} (route 'inspection.destroy').
     */
    public function destroy(Request $request, Inspection $inspection)
    {
        // Enforce inspector authorization before deleting
        $this->authorizeInspector($request);

        // Delete the Inspection record from storage
        $inspection->delete();

        // Redirect back to the Inspections tab with a flash success banner
        return redirect()->route('maintenance.index', ['tab' => 'inspections'])
            ->with('success', 'Inspection record successfully deleted!');
    }
}
