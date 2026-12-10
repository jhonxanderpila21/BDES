<?php

// Controller namespace for HTTP request handlers.
namespace App\Http\Controllers;

// Form requests for creating and updating incident/reported-asset records.
use App\Http\Requests\StoreReportedAssetRequest;
use App\Http\Requests\UpdateReportedAssetRequest;
// Eloquent models for assets, incident reports, and assignable users.
use App\Models\Asset;
use App\Models\ReportedAsset;
use App\Models\User;
// Domain service defining reported-asset statuses, types, and workflow transitions.
use App\Services\ReportedAssetService;
// Incoming HTTP request object.
use Illuminate\Http\Request;

/**
 * Manages incident and damage reports for barangay assets, including confirmation,
 * personnel assignment, receipt uploads, and governed status transitions.
 * Connected to `reported-assets.*` routes in routes/web.php and views under
 * resources/views/asset-operations/reported-assets/.
 */
class ReportedAssetController extends Controller
{
    /**
     * Display a listing of reports with dashboard summary.
     * Connected to GET /reported-assets (`reported-assets.index`).
     */
    public function index(Request $request)
    {
        // Normalize any legacy Escalated/Closed statuses in existing records
        ReportedAsset::where('status', ReportedAssetService::STATUS_ESCALATED)->update(['status' => ReportedAssetService::STATUS_ONGOING]);
        ReportedAsset::where('status', ReportedAssetService::STATUS_CLOSED)->update(['status' => ReportedAssetService::STATUS_DONE]);

        // Start eager-loaded query for table rows and modal details.
        $query = ReportedAsset::with(['asset', 'reporter', 'assignedPersonnel', 'confirmedByUser']);

        // Search across asset name, category, location, and incident description.
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('asset_name', 'like', "%{$search}%")
                  ->orWhere('asset_category', 'like', "%{$search}%")
                  ->orWhere('location', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        // Apply multi-value category, report-type, and status filters via Controller::filterValues().
        if ($cats = $this->filterValues($request, 'asset_category')) {
            $query->whereIn('asset_category', $cats);
        }
        if ($rTypes = $this->filterValues($request, 'reported_type')) {
            $query->whereIn('reported_type', $rTypes);
        }
        if ($statuses = $this->filterValues($request, 'status')) {
            $query->whereIn('status', $statuses);
        }

        // Time / Timeframe Filter (preset date ranges plus explicit date bounds).
        if ($request->filled('timeframe')) {
            match ($request->timeframe) {
                'today'      => $query->whereDate('reported_date', \Carbon\Carbon::today()),
                'this_week'  => $query->whereBetween('reported_date', [\Carbon\Carbon::now()->startOfWeek(), \Carbon\Carbon::now()->endOfWeek()]),
                'this_month' => $query->whereMonth('reported_date', \Carbon\Carbon::now()->month)->whereYear('reported_date', \Carbon\Carbon::now()->year),
                'this_year'  => $query->whereYear('reported_date', \Carbon\Carbon::now()->year),
                default      => null,
            };
        }
        if ($request->filled('date_from')) {
            $query->whereDate('reported_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('reported_date', '<=', $request->date_to);
        }

        // Paginate results at 10 per page while preserving active query string filters.
        $reports = $query->orderBy('id', 'asc')->paginate(10)->withQueryString();

        // Dashboard summary â€” counts per status
        $statusCounts = [];
        foreach (ReportedAssetService::statuses() as $status) {
            $statusCounts[$status] = ReportedAsset::where('status', $status)->count();
        }

        // Dropdown data (sorted in ascending order) for filter controls and create/edit modals.
        $assetCategories = ReportedAsset::select('asset_category')->distinct()->orderBy('asset_category')->pluck('asset_category');
        $reportedTypes = collect(ReportedAssetService::reportedTypes())->sort()->values()->all();
        $statuses = collect(ReportedAssetService::statuses())->sort()->values()->all();
        $assets = Asset::with('category')->orderBy('name')->get();
        $locations = \App\Models\Location::orderBy('name')->pluck('name');
        $personnelOptions = User::where('is_active', true)->orderBy('name')->get();

        // Render the reported assets index Blade view with paginated rows, counts, and options.
        return view('asset-operations.reported-assets.index', compact(
            'reports',
            'statusCounts',
            'assetCategories',
            'reportedTypes',
            'statuses',
            'assets',
            'locations',
            'personnelOptions'
        ));
    }

    /**
     * Authorize that the user has permission to create or edit reports.
     * Blocks unauthenticated users, viewers, and staff from write operations.
     */
    protected function authorizeEditor(Request $request): void
    {
        // Retrieve current user and abort with HTTP 403 if read-only/staff.
        $user = $request->user();
        if (!$user || $user->isViewer() || $user->hasRole('viewer', 'staff')) {
            abort(403, 'Unauthorized action. Filing and modifying asset reports is restricted for staff members.');
        }
    }

    /**
     * Show form to create a report (restricted for staff).
     * Creation uses the modal on reported-assets.index, so direct visits redirect there.
     */
    public function create(Request $request)
    {
        // Enforce editor permission before redirecting to the index page.
        $this->authorizeEditor($request);
        return redirect()->route('reported-assets.index');
    }

    /**
     * Display a single report with its full status history timeline.
     * Connected to GET /reported-assets/{reported_asset} (`reported-assets.show`).
     */
    public function show(Request $request, ReportedAsset $reportedAsset)
    {
        // Eager-load linked asset, reporter, status audit timeline, receipts, personnel, and confirmer.
        $reportedAsset->load(['asset', 'reporter', 'statusHistories.changedByUser', 'receipts', 'assignedPersonnel', 'confirmedByUser']);

        // Return JSON payload for AJAX/API consumers.
        if ($request->wantsJson()) {
            return response()->json($reportedAsset);
        }

        // Compute valid next workflow statuses and active personnel options for action modals.
        $allowedNext = ReportedAssetService::allowedNextStatuses($reportedAsset->status);
        $personnelOptions = User::where('is_active', true)->orderBy('name')->get();

        // Render the single report detail view.
        return view('asset-operations.reported-assets.show', compact('reportedAsset', 'allowedNext', 'personnelOptions'));
    }

    /**
     * Confirm a reported asset and optionally assign personnel / transition status.
     * Connected to POST /reported-assets/{reported_asset}/confirm (`reported-assets.confirm`).
     */
    public function confirmReport(Request $request, ReportedAsset $reportedAsset)
    {
        // Ensure only authorized editors can confirm incident reports.
        $this->authorizeEditor($request);

        // Validate optional personnel IDs and confirmation notes.
        $validated = $request->validate([
            'personnel'   => ['nullable', 'array'],
            'personnel.*' => ['exists:users,id'],
            'notes'       => ['nullable', 'string', 'max:1000'],
        ]);

        // Stamp confirmation timestamp and confirming user ID.
        $reportedAsset->confirmed_at = now();
        $reportedAsset->confirmed_by = auth()->id();

        // If personnel provided, sync them
        if ($request->has('personnel')) {
            $reportedAsset->assignedPersonnel()->sync($validated['personnel'] ?? []);
        }

        // Automatic status progression if pending or for review
        $oldStatus = $reportedAsset->status;
        $newStatus = null;
        if (in_array($reportedAsset->status, [ReportedAssetService::STATUS_PENDING, ReportedAssetService::STATUS_FOR_REVIEW])) {
            $newStatus = ReportedAssetService::STATUS_ONGOING;
            $reportedAsset->status = $newStatus;
        }

        // Persist confirmation metadata and any status update.
        $reportedAsset->save();

        // Record history log entry detailing confirmer, notes, and assigned staff.
        $notesText = 'Report confirmed by ' . auth()->user()->name . '.';
        if (!empty($validated['notes'])) {
            $notesText .= ' Notes: ' . $validated['notes'];
        }
        if (!empty($validated['personnel'])) {
            $personnelNames = User::whereIn('id', $validated['personnel'])->pluck('name')->implode(', ');
            $notesText .= ' Assigned personnel: ' . $personnelNames . '.';
        }

        // Append a status history row for auditability.
        $reportedAsset->statusHistories()->create([
            'from_status' => $oldStatus,
            'to_status'   => $newStatus ?? $oldStatus,
            'changed_by'  => auth()->id(),
            'notes'       => $notesText,
        ]);

        // Redirect back to the referring page with confirmation flash.
        return redirect()->back()->with('success', 'Report successfully confirmed and personnel assigned.');
    }

    /**
     * Assign or update personnel assigned to work on the reported asset.
     * Connected to POST /reported-assets/{reported_asset}/assign-personnel (`reported-assets.assign-personnel`).
     */
    public function assignPersonnel(Request $request, ReportedAsset $reportedAsset)
    {
        // Enforce write access before modifying assigned personnel.
        $this->authorizeEditor($request);

        // Validate personnel user IDs and optional assignment notes.
        $validated = $request->validate([
            'personnel'   => ['nullable', 'array'],
            'personnel.*' => ['exists:users,id'],
            'notes'       => ['nullable', 'string', 'max:1000'],
        ]);

        // Sync pivot table entries for assigned personnel.
        $personnelIds = $validated['personnel'] ?? [];
        $reportedAsset->assignedPersonnel()->sync($personnelIds);

        // Resolve readable names for the status history log entry.
        $personnelNames = !empty($personnelIds)
            ? User::whereIn('id', $personnelIds)->pluck('name')->implode(', ')
            : 'None';

        // Build audit note describing who updated the assignments.
        $notesText = 'Assigned personnel updated by ' . auth()->user()->name . ': ' . $personnelNames;
        if (!empty($validated['notes'])) {
            $notesText .= '. Notes: ' . $validated['notes'];
        }

        // Record the assignment update in the report's status history timeline.
        $reportedAsset->statusHistories()->create([
            'from_status' => $reportedAsset->status,
            'to_status'   => $reportedAsset->status,
            'changed_by'  => auth()->id(),
            'notes'       => $notesText,
        ]);

        // Redirect back with success banner.
        return redirect()->back()->with('success', 'Assigned personnel successfully updated.');
    }

    /**
     * Show form to edit a report (restricted for staff).
     * Editing is done inline/via modal from the index page.
     */
    public function edit(Request $request, ReportedAsset $reportedAsset)
    {
        // Enforce editor permission before redirecting.
        $this->authorizeEditor($request);
        return redirect()->route('reported-assets.index');
    }

    /**
     * Store a newly created report.
     * Connected to POST /reported-assets (`reported-assets.store`) via StoreReportedAssetRequest.
     */
    public function store(StoreReportedAssetRequest $request)
    {
        // Verify the authenticated user is permitted to file reports.
        $this->authorizeEditor($request);

        // Retrieve validated payload and set default reporter, status, and report date.
        $validated = $request->validated();
        $validated['reported_by'] = auth()->id();
        $validated['status'] = ReportedAssetService::STATUS_PENDING;
        $validated['reported_date'] = $validated['reported_date'] ?? now()->format('Y-m-d');

        // Extract non-column fields (assigned personnel and immediate confirmation flag).
        $personnel = $validated['personnel'] ?? [];
        $confirmImmediately = $request->boolean('confirm_immediately');

        // If confirmed on creation, mark confirmation metadata and jump status to Ongoing.
        if ($confirmImmediately) {
            $validated['confirmed_at'] = now();
            $validated['confirmed_by'] = auth()->id();
            $validated['status'] = ReportedAssetService::STATUS_ONGOING;
        }

        // Remove relational/upload keys before creating the ReportedAsset row, then attach receipts via ReceiptService.
        unset($validated['personnel'], $validated['confirm_immediately'], $validated['receipts'], $validated['receipt_reference_number']);
        $report = ReportedAsset::create($validated);
        \App\Services\ReceiptService::attachFromRequest($report, $request);

        // Attach any selected personnel to the newly created report.
        if (!empty($personnel)) {
            $report->assignedPersonnel()->sync($personnel);
        }

        // Log initial status in the status history timeline.
        $report->statusHistories()->create([
            'from_status' => null,
            'to_status'   => $report->status,
            'changed_by'  => auth()->id(),
            'notes'       => $confirmImmediately ? 'Report created and confirmed immediately.' : 'Report created.',
        ]);

        // Redirect back to the reports listing with success notice.
        return redirect()->route('reported-assets.index')
            ->with('success', 'Report submitted successfully!');
    }

    /**
     * Update the specified report's editable fields (not status).
     * Connected to PUT/PATCH /reported-assets/{reported_asset} (`reported-assets.update`).
     */
    public function update(UpdateReportedAssetRequest $request, ReportedAsset $reportedAsset)
    {
        // Ensure user has edit privileges.
        $this->authorizeEditor($request);

        // Extract validated fields and sync assigned personnel if included in payload.
        $validated = $request->validated();
        if ($request->has('personnel')) {
            $reportedAsset->assignedPersonnel()->sync($validated['personnel'] ?? []);
            unset($validated['personnel']);
        }

        // Persist updated report details.
        $reportedAsset->update($validated);

        // Redirect back to the reports index with confirmation.
        return redirect()->route('reported-assets.index')
            ->with('success', 'Report successfully updated!');
    }

    /**
     * Remove the specified report (admin-only).
     * Connected to DELETE /reported-assets/{reported_asset} (`reported-assets.destroy`).
     */
    public function destroy(Request $request, ReportedAsset $reportedAsset)
    {
        // Strictly require administrator privileges to delete incident report records.
        $user = $request->user();
        if (!$user || $user->isViewer() || $user->hasRole('viewer', 'staff') || !$user->isAdmin()) {
            abort(403, 'Unauthorized. Only administrators can delete reported asset records.');
        }

        // Soft-delete or delete the report record.
        $reportedAsset->delete();

        // Redirect back to the reports list with confirmation message.
        return redirect()->route('reported-assets.index')
            ->with('success', 'Report successfully deleted!');
    }

    /**
     * Change the status of a report through the governed workflow.
     * Connected to POST /reported-assets/{reported_asset}/change-status (`reported-assets.change-status`).
     */
    public function changeStatus(Request $request, ReportedAsset $reportedAsset)
    {
        // Block viewers and staff from advancing workflow status.
        $user = $request->user();
        if (!$user || $user->isViewer() || $user->hasRole('viewer', 'staff')) {
            abort(403, 'Unauthorized action. Status changes require operational permissions.');
        }

        // Validate target status and optional transition notes.
        $validated = $request->validate([
            'new_status' => ['required', 'string'],
            'notes'      => ['nullable', 'string'],
        ]);

        // Delegate transition validation and history logging to ReportedAsset::changeStatus().
        $success = $reportedAsset->changeStatus(
            $validated['new_status'],
            auth()->id(),
            $validated['notes'] ?? null
        );

        if (!$success) {
            return redirect()->back()->withErrors([
                'new_status' => "Invalid status transition: {$reportedAsset->status} â†’ {$validated['new_status']}.",
            ]);
        }

        return redirect()->route('reported-assets.show', $reportedAsset)
            ->with('success', "Status changed to \"{$validated['new_status']}\" successfully!");
    }
}
