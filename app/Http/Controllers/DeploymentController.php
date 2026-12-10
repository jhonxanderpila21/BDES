<?php

// Declare the controller namespace under App\Http\Controllers
namespace App\Http\Controllers;

// Import Eloquent models, lifecycle/audit services, request, transaction/authorization facades, and Rule validator
use App\Models\Asset;
use App\Models\AssetReturn;
use App\Models\Deployment;
use App\Models\Location;
use App\Models\User;
use App\Services\AssetLifecycleService;
use App\Services\AuditTrailService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Resource and workflow controller for Asset Deployments & Returns (routes/web.php: deployment.*, deployment.history, deployment.return).
 * Manages dispatching available equipment, tracking return custody/condition, rendering unified history logs, and updating/deleting dispatches.
 */
class DeploymentController extends Controller
{
    /**
     * Display a listing of deployments and returns.
     * Handles GET /deployment (route 'deployment.index') and renders resources/views/asset-operations/deployment/index.blade.php.
     */
    public function index(Request $request)
    {
        // Eager-load asset taxonomy, return custody receiver, approving officer, creator, and uploaded receipt attachments
        $query = Deployment::with([
            'asset.category',
            'asset.type',
            'returnRecord.receivedByUser',
            'approvedByUser',
            'user',
            'receipts',
        ]);

        // Search across deployment destination, team, custodian, purpose, linked asset name/code, and return details
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('destination', 'like', "%{$search}%")
                    ->orWhere('assigned_team', 'like', "%{$search}%")
                    ->orWhere('responsible_person', 'like', "%{$search}%")
                    ->orWhere('purpose', 'like', "%{$search}%")
                    ->orWhereHas('asset', function ($assetQuery) use ($search) {
                        $assetQuery->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%");
                    })
                    ->orWhereHas('returnRecord', function ($returnQuery) use ($search) {
                        $returnQuery->where('returned_by', 'like', "%{$search}%")
                            ->orWhere('actual_location', 'like', "%{$search}%");
                    });
            });
        }

        // Filter by Status using Controller::filterValues(), restricted to valid deployment lifecycle states
        if ($statuses = $this->filterValues($request, 'status')) {
            $allowed = array_values(array_intersect($statuses, ['active', 'pending_return', 'returned']));
            if (!empty($allowed)) {
                $query->whereIn('status', $allowed);
            }
        }

        // Order deployments chronologically by ID and paginate 10 rows per page while keeping query params
        $deployments = $query->orderBy('id', 'asc')->paginate(10)->withQueryString();

        // Status counts for summary metric cards across all deployment records
        $statusCounts = [
            'total'          => Deployment::count(),
            'active'         => Deployment::where('status', 'active')->count(),
            'pending_return' => Deployment::where('status', 'pending_return')->count(),
            'returned'       => Deployment::where('status', 'returned')->count(),
        ];

        // Available assets that can be deployed (exclude 'fair' and 'poor' condition assets that need maintenance)
        $availableAssets = Asset::with('category')
            ->where('status', 'available')
            ->whereNotIn('condition', ['fair', 'poor'])
            ->orderBy('code')
            ->orderBy('name')
            ->get();

        // Active deployments for quick return modal (any deployment not yet returned)
        $activeDeployments = Deployment::with(['asset.category', 'asset.type', 'approvedByUser'])
            ->where('status', '!=', 'returned')
            ->orderBy('id', 'asc')
            ->get();

        // Load reference lists of facilities and users for dispatch/return modal dropdowns
        $locations = Location::orderBy('name')->get();
        $users = User::orderBy('name')->get();
        $maintenanceUsers = User::where('is_active', true)
            ->whereNotIn('role', ['administrator', 'admin', 'viewer', 'staff'])
            ->orderBy('name')
            ->get();

        // Render resources/views/asset-operations/deployment/index.blade.php with all datasets
        return view('asset-operations.deployment.index', compact(
            'deployments',
            'statusCounts',
            'availableAssets',
            'activeDeployments',
            'locations',
            'users',
            'maintenanceUsers'
        ));
    }

    /**
     * Display the complete Deployment & Return History event log.
     * Handles GET /deployment/history (route 'deployment.history') and renders asset-operations.deployment.history.
     */
    public function history(Request $request)
    {
        // Read search text, event type filter, and date range bounds from the request query
        $search    = trim((string) $request->get('search', ''));
        $eventType = $request->get('event_type', 'all'); // all, deployed, returned, overdue
        $dateFrom  = $request->get('date_from');
        $dateTo    = $request->get('date_to');

        // Load all deployments and valid asset returns (excluding orphaned returns referencing deleted deployments)
        $deployments = Deployment::with(['asset.category', 'approvedByUser'])->get();
        $returns     = AssetReturn::with(['asset.category', 'deployment', 'receivedByUser'])
            ->where(fn ($q) => $q->whereNull('deployment_id')->orWhereHas('deployment'))
            ->get();

        // Collect normalized timeline event arrays from both deployments and returns
        $events = collect();

        // 1. Build "Deployed" history entries
        foreach ($deployments as $dep) {
            // Determine sorting timestamp from created_at or start of deployment_date
            $eventTimestamp = $dep->created_at ?? ($dep->deployment_date ? $dep->deployment_date->copy()->startOfDay() : now());
            $opDate         = $dep->deployment_date ?? $eventTimestamp;
            // Resolve borrower display label across resident borrower_name, responsible_person, or assigned_team
            $borrower       = $dep->borrower_name ?: ($dep->responsible_person ?: ($dep->assigned_team ?: 'Field Team'));

            $events->push([
                'event_type'       => 'deployed',
                'is_overdue'       => $dep->isOverdue(),
                'logged_at'        => $eventTimestamp,
                'operation_date'   => $opDate,
                'expected_return'  => $dep->expected_return_date,
                'asset'            => $dep->asset,
                'asset_id'         => $dep->asset_id,
                'destination'      => $dep->destination,
                'location_note'    => $dep->purpose,
                'person_label'     => 'Borrower',
                'person_name'      => $borrower,
                'officer_label'    => 'Approved by',
                'officer_name'     => $dep->approvedByUser?->name,
                'condition_before' => $dep->condition_before,
                'condition_after'  => null,
                'damage_notes'     => null,
                'deployment_id'    => $dep->id,
            ]);
        }

        // 2. Build "Returned" history entries (every return creates its own newest-first log entry)
        foreach ($returns as $ret) {
            // Link back to parent deployment if available to inherit destination and before-condition
            $dep            = $ret->deployment;
            $eventTimestamp = $ret->updated_at ?? $ret->created_at ?? ($ret->return_date ? $ret->return_date->copy()->endOfDay() : now());
            $opDate         = $ret->return_date ?? $eventTimestamp;
            $returnedBy     = $ret->returned_by ?: ($dep?->borrower_name ?: ($dep?->responsible_person ?: 'Borrower'));

            $events->push([
                'event_type'       => 'returned',
                'is_overdue'       => false,
                'logged_at'        => $eventTimestamp,
                'operation_date'   => $opDate,
                'expected_return'  => $dep?->expected_return_date,
                'asset'            => $ret->asset ?? $dep?->asset,
                'asset_id'         => $ret->asset_id ?? $dep?->asset_id,
                'destination'      => $dep?->destination ?? 'Field Deployment',
                'location_note'    => $ret->actual_location ? "Stored at: {$ret->actual_location}" : null,
                'person_label'     => 'Returned by',
                'person_name'      => $returnedBy,
                'officer_label'    => 'Received by',
                'officer_name'     => $ret->receivedByUser?->name,
                'condition_before' => $dep?->condition_before,
                'condition_after'  => $ret->condition,
                'damage_notes'     => $ret->damage_notes,
                'deployment_id'    => $ret->deployment_id,
            ]);
        }

        // Compute unfiltered event summary counters for the history header cards
        $summary = [
            'total_events' => $events->count(),
            'deployments'  => $deployments->count(),
            'returns'      => $returns->count(),
            'overdue'      => $deployments->filter(fn ($d) => $d->isOverdue())->count(),
        ];

        // Apply filters by event category ('deployed', 'returned', or 'overdue')
        if ($eventType === 'deployed') {
            $events = $events->where('event_type', 'deployed');
        } elseif ($eventType === 'returned') {
            $events = $events->where('event_type', 'returned');
        } elseif ($eventType === 'overdue') {
            $events = $events->where('is_overdue', true);
        }

        // Filter events in memory when a search keyword is entered across asset, destination, personnel, or damage notes
        if ($search !== '') {
            $needle = mb_strtolower($search);
            $events = $events->filter(function ($e) use ($needle) {
                $haystack = implode(' ', array_filter([
                    $e['asset']?->name,
                    $e['asset']?->code,
                    $e['asset']?->category?->name,
                    $e['destination'],
                    $e['location_note'],
                    $e['person_name'],
                    $e['officer_name'],
                    $e['damage_notes'],
                ]));
                return str_contains(mb_strtolower($haystack), $needle);
            });
        }

        // Filter events on or after date_from (start of day)
        if (!empty($dateFrom)) {
            $from = \Carbon\Carbon::parse($dateFrom)->startOfDay();
            $events = $events->filter(fn ($e) => $e['operation_date'] && \Carbon\Carbon::parse($e['operation_date'])->gte($from));
        }

        // Filter events on or before date_to (end of day)
        if (!empty($dateTo)) {
            $to = \Carbon\Carbon::parse($dateTo)->endOfDay();
            $events = $events->filter(fn ($e) => $e['operation_date'] && \Carbon\Carbon::parse($e['operation_date'])->lte($to));
        }

        // Sort newest activity at the very top (so newly deployed or newly returned items appear first)
        $sorted = $events->sortByDesc(fn ($e) => $e['logged_at']->getTimestamp())->values();

        // Manually paginate the combined event log (15 rows per page) while retaining active filters
        $perPage     = 15;
        $currentPage = \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPage();
        $history     = new \Illuminate\Pagination\LengthAwarePaginator(
            $sorted->forPage($currentPage, $perPage)->values(),
            $sorted->count(),
            $perPage,
            $currentPage,
            [
                'path'  => $request->url(),
                'query' => $request->query(),
            ]
        );

        // Render resources/views/asset-operations/deployment/history.blade.php
        return view('asset-operations.deployment.history', compact('history', 'summary', 'eventType'));
    }

    /**
     * Authorize that the current user can manage deployments.
     * Denies viewer and general staff users with HTTP 403.
     */
    protected function authorizeEditor(Request $request): void
    {
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }
    }

    /**
     * Show the form for creating a new deployment (redirect to index for modal).
     * Handles GET /deployment/create (route 'deployment.create').
     */
    public function create(Request $request)
    {
        // Enforce editor permissions before redirecting to the modal-based deployment index
        $this->authorizeEditor($request);

        return redirect()->route('deployment.index');
    }

    /**
     * Display the specified deployment.
     * Returns JSON for AJAX modal detail views or redirects to deployment.index filtered to the record.
     */
    public function show(Request $request, Deployment $deployment)
    {
        // Eager-load asset taxonomy, return record receiver, approver, creator, and receipts
        $deployment->load([
            'asset.category',
            'asset.type',
            'returnRecord.receivedByUser',
            'approvedByUser',
            'user',
            'receipts',
        ]);

        // Return JSON payload for AJAX/modal requests
        if ($request->wantsJson() || $request->ajax()) {
            return response()->json($deployment);
        }

        // Redirect browser requests to deployment.index pre-searched by asset code or destination
        return redirect()->route('deployment.index', [
            'search' => $deployment->asset->code ?? $deployment->destination,
        ]);
    }

    /**
     * Show the form for editing the specified deployment (redirect to index for modal).
     */
    public function edit(Request $request, Deployment $deployment)
    {
        // Enforce editor permissions before redirecting to the index page
        $this->authorizeEditor($request);

        return redirect()->route('deployment.index');
    }

    /**
     * Store a newly created deployment.
     * Handles POST /deployment (route 'deployment.store'): validates asset availability, creates Deployment,
     * attaches receipts, transitions Asset status to 'deployed', and logs to AuditTrailService.
     */
    public function store(Request $request)
    {
        // Verify editor role and policy authorization via DeploymentPolicy::create()
        $this->authorizeEditor($request);
        Gate::authorize('create', Deployment::class);

        // Normalize text inputs by stripping HTML tags and trimming whitespace
        $input = $request->all();
        foreach (['destination', 'assigned_team', 'responsible_person', 'purpose', 'borrower_name', 'borrower_contact', 'borrower_address', 'borrower_id_type', 'borrower_id_number'] as $f) {
            if (isset($input[$f])) {
                $input[$f] = strip_tags(trim($input[$f]));
            }
        }
        // Merge sanitized text values back into Request
        $request->merge($input);

        // Build validation rules ensuring the selected asset is currently available and not in fair/poor condition, merged with ReceiptService rules
        $rules = array_merge([
            'asset_id'             => [
                'required',
                Rule::exists('assets', 'id')
                    ->where('status', 'available')
                    ->whereNotIn('condition', ['fair', 'poor']),
            ],
            'borrower_type'        => ['required', 'in:personnel,resident'],
            'destination'          => ['required', 'string', 'max:255'],
            'assigned_team'        => ['nullable', 'string', 'max:255'],
            'responsible_person'   => ['required_if:borrower_type,resident', 'nullable', 'string', 'max:255'],
            'borrower_name'        => ['required_if:borrower_type,resident', 'nullable', 'string', 'max:255'],
            'borrower_contact'     => ['nullable', 'string', 'max:50'],
            'borrower_address'     => ['nullable', 'string', 'max:255'],
            'borrower_id_type'     => ['nullable', 'string', 'max:50'],
            'borrower_id_number'   => ['nullable', 'string', 'max:100'],
            'condition_before'     => ['nullable', 'in:excellent,good,fair,poor'],
            'approved_by'          => ['nullable', 'exists:users,id'],
            'deployment_date'      => ['required', 'date'],
            'expected_return_date' => ['nullable', 'date', 'after_or_equal:deployment_date'],
            'purpose'              => ['required', 'string'],
        ], \App\Services\ReceiptService::rules());

        // Merge custom deployment validation error messages with ReceiptService messages
        $messages = array_merge([
            'asset_id.exists' => 'The selected asset is either not found or already deployed/unavailable.',
            'expected_return_date.after_or_equal' => 'The expected return date must be on or after the deployment date.',
        ], \App\Services\ReceiptService::messages());

        // Validate input and drop non-column receipt keys before creating Deployment
        $validated = $request->validate($rules, $messages);
        unset($validated['receipts'], $validated['receipt_reference_number']);

        // Initialize new deployments as 'active' and default borrower_type to 'personnel'
        $validated['status'] = 'active';
        $validated['borrower_type'] = $validated['borrower_type'] ?? 'personnel';

        // For resident borrowers, mirror borrower_name into responsible_person and tag team as 'Resident Borrower'
        if ($validated['borrower_type'] === 'resident' && !empty($validated['borrower_name'])) {
            $validated['responsible_person'] = $validated['borrower_name'];
            $validated['assigned_team'] = 'Resident Borrower';
        }

        // Default approving officer to current user and responsible_person to assigned_team or current user
        if (empty($validated['approved_by'])) {
            $validated['approved_by'] = auth()->id();
        }
        if (empty($validated['responsible_person'])) {
            $validated['responsible_person'] = !empty($validated['assigned_team']) ? $validated['assigned_team'] : (auth()->user()?->name ?? 'Field Response Team');
        }

        // Execute deployment creation, receipt upload, asset status transition, and audit logging atomically
        DB::transaction(function () use ($validated, $request) {
            // Look up the deployed Asset to capture its baseline condition_before if omitted
            $asset = Asset::find($validated['asset_id']);
            if (empty($validated['condition_before']) && $asset) {
                $validated['condition_before'] = $asset->condition;
            }

            // Create the Deployment record and attach any uploaded proof-of-dispatch receipts
            $deployment = Deployment::create($validated);
            \App\Services\ReceiptService::attachFromRequest($deployment, $request);

            // Transition the Asset lifecycle state to 'deployed' using AssetLifecycleService (with direct update fallback)
            if ($asset) {
                if (AssetLifecycleService::canTransition($asset, AssetLifecycleService::STATUS_DEPLOYED)) {
                    AssetLifecycleService::transition(
                        $asset,
                        AssetLifecycleService::STATUS_DEPLOYED,
                        "Dispatched to [{$deployment->destination}] for mission: " . ($deployment->purpose ?? 'Emergency response')
                    );
                } else {
                    $asset->update(['status' => 'deployed']);
                }
            }

            // Write an audit log entry recording the dispatch and custodian assignment
            AuditTrailService::log(
                'created',
                $deployment,
                "Asset [{$asset?->code}] deployed to [{$deployment->destination}]. Assigned custodian: {$deployment->responsible_person}.",
                null,
                $deployment->only(['asset_id', 'destination', 'responsible_person', 'deployment_date', 'expected_return_date'])
            );
        });

        // Redirect back to deployment.index with a success flash banner
        return redirect()->route('deployment.index')
            ->with('success', 'Asset deployment successfully created!');
    }

    /**
     * Record a return for an existing deployment.
     * Handles POST /deployment/{deployment}/return (route 'deployment.return').
     * Creates/updates AssetReturn custody record, marks deployment returned, updates asset condition/status/location, and logs audit events.
     */
    public function returnAsset(Request $request, Deployment $deployment)
    {
        // Verify editor role and policy authorization via DeploymentPolicy::return()
        $this->authorizeEditor($request);
        Gate::authorize('return', $deployment);

        // Normalize text inputs (strip HTML tags and trim whitespace)
        $input = $request->all();
        if (isset($input['returned_by'])) {
            $input['returned_by'] = strip_tags(trim($input['returned_by']));
        }
        if (isset($input['damage_notes'])) {
            $input['damage_notes'] = strip_tags(trim($input['damage_notes']));
        }
        if (isset($input['missing_accessories'])) {
            $input['missing_accessories'] = strip_tags(trim($input['missing_accessories']));
        }
        if (isset($input['actual_location'])) {
            $input['actual_location'] = strip_tags(trim($input['actual_location']));
        }
        $request->merge($input);

        // Extract deployment date string to enforce that return_date is on or after deployment_date
        $depDate = $deployment->deployment_date ? \Carbon\Carbon::parse($deployment->deployment_date)->toDateString() : null;

        // Combine return verification rules with ReceiptService attachment rules
        $rules = array_merge([
            'return_date'         => array_merge(['required', 'date'], $depDate ? ['after_or_equal:' . $depDate] : []),
            'returned_by'         => ['nullable', 'string', 'max:255'],
            'received_by'         => ['nullable', 'exists:users,id'],
            'condition'           => ['required', 'in:excellent,good,fair,poor'],
            'damage_notes'        => ['nullable', 'string'],
            'missing_accessories' => ['nullable', 'string'],
            'actual_location'     => ['nullable', 'string', 'max:255'],
            'status'              => ['required', 'in:received,damage_noted,incomplete_accessories'],
        ], \App\Services\ReceiptService::rules());

        // Provide clear feedback if return_date precedes the original deployment_date
        $messages = array_merge([
            'return_date.after_or_equal' => "The return date cannot precede the deployment date ({$depDate}).",
        ], \App\Services\ReceiptService::messages());

        // Validate input and remove non-column receipt parameters
        $validated = $request->validate($rules, $messages);
        unset($validated['receipts'], $validated['receipt_reference_number']);

        // Default receiver to authenticated user and returned_by to the deployment custodian/team
        if (empty($validated['received_by'])) {
            $validated['received_by'] = auth()->id();
        }
        if (empty($validated['returned_by'])) {
            $validated['returned_by'] = $deployment->responsible_person ?? ($deployment->assigned_team ?? auth()->user()?->name);
        }

        // Persist return record, deployment transition, asset condition/location sync, and audit logs atomically
        DB::transaction(function () use ($validated, $deployment, $request) {
            // Create or update return record linked to deployment
            $returnRecord = $deployment->returnRecord()->updateOrCreate(
                ['deployment_id' => $deployment->id],
                [
                    'asset_id'            => $deployment->asset_id,
                    'returned_by'         => $validated['returned_by'] ?? $deployment->responsible_person ?? $deployment->assigned_team,
                    'received_by'         => $validated['received_by'],
                    'return_date'         => $validated['return_date'],
                    'condition'           => $validated['condition'],
                    'damage_notes'        => $validated['damage_notes'] ?? null,
                    'missing_accessories' => $validated['missing_accessories'] ?? null,
                    'actual_location'     => $validated['actual_location'] ?? null,
                    'status'              => $validated['status'],
                ]
            );

            // Attach any supporting return inspection receipts/photos onto the deployment
            \App\Services\ReceiptService::attachFromRequest($deployment, $request);

            // Transition deployment status to returned
            $deployment->update(['status' => 'returned']);

            // Update asset status and condition based on verified post-operation condition
            $asset = $deployment->asset;
            if ($asset) {
                // Map returned condition to operational status: fair -> under_maintenance, poor -> out_of_service, else available
                $newAssetStatus = match ($validated['condition']) {
                    'fair'  => 'under_maintenance',
                    'poor'  => 'out_of_service',
                    default => 'available',
                };
                $asset->status = $newAssetStatus;
                $asset->condition = $validated['condition'];

                // Sync location if matched by exact facility name
                if (!empty($validated['actual_location'])) {
                    $matchedLocation = Location::where('name', $validated['actual_location'])->first();
                    if ($matchedLocation) {
                        $asset->location_id = $matchedLocation->id;
                    }
                }

                // Persist updated asset status, condition, and optional location_id
                $asset->save();

                // Log the asset status/condition transition to the audit trail
                AuditTrailService::log(
                    'status_changed',
                    $asset,
                    "Asset returned from deployment to [{$deployment->destination}]. Post-operation condition: [{$validated['condition']}]. Returned to: " . ($validated['actual_location'] ?? 'Station'),
                    ['status' => 'deployed'],
                    ['status' => $newAssetStatus, 'condition' => $asset->condition]
                );
            }

            // Log custody verification on the AssetReturn record
            AuditTrailService::log(
                'created',
                $returnRecord,
                "Return custody verified for deployment #{$deployment->id}. Condition: {$validated['condition']}.",
                null,
                $returnRecord->toArray()
            );
        });

        // Redirect back to deployment.index confirming both return logging and inventory update
        return redirect()->route('deployment.index')
            ->with('success', 'Asset return successfully recorded and inventory status updated!');
    }

    /**
     * Update the specified deployment.
     * Handles PUT/PATCH /deployment/{deployment} (route 'deployment.update').
     */
    public function update(Request $request, Deployment $deployment)
    {
        // Verify editor role and policy authorization via DeploymentPolicy::update()
        $this->authorizeEditor($request);
        Gate::authorize('update', $deployment);

        // Validate editable deployment metadata alongside ReceiptService attachment rules
        $validated = $request->validate(array_merge([
            'destination'          => ['required', 'string', 'max:255'],
            'assigned_team'        => ['nullable', 'string', 'max:255'],
            'responsible_person'   => ['nullable', 'string', 'max:255'],
            'deployment_date'      => ['required', 'date'],
            'expected_return_date' => ['nullable', 'date', 'after_or_equal:deployment_date'],
            'purpose'              => ['nullable', 'string'],
            'status'               => ['nullable', 'string', 'in:active,pending_return,returned'],
        ], \App\Services\ReceiptService::rules()), array_merge([
            'expected_return_date.after_or_equal' => 'The expected return date must be on or after the deployment date.',
        ], \App\Services\ReceiptService::messages()));

        // Status is managed exclusively via the deployment dispatch and return verification flows.
        // It cannot be changed via edit, preserving returned status and asset consistency.
        unset($validated['status'], $validated['receipts'], $validated['receipt_reference_number']);

        // Persist updated deployment fields, attach any new receipts, and record an audit log atomically
        DB::transaction(function () use ($validated, $deployment, $request) {
            $deployment->update($validated);
            \App\Services\ReceiptService::attachFromRequest($deployment, $request);

            AuditTrailService::log('updated', $deployment, "Deployment #{$deployment->id} details updated.");
        });

        // Redirect back to deployment.index with confirmation message
        return redirect()->route('deployment.index')
            ->with('success', 'Deployment details successfully updated!');
    }

    /**
     * Remove the specified deployment.
     * Handles DELETE /deployment/{deployment} (route 'deployment.destroy') and releases unreturned assets back to 'available'.
     */
    public function destroy(Deployment $deployment)
    {
        // Verify editor role and policy authorization via DeploymentPolicy::delete()
        $this->authorizeEditor(request());
        Gate::authorize('delete', $deployment);

        // Atomically release the asset (if still deployed), log deletion, and remove the deployment record
        DB::transaction(function () use ($deployment) {
            $asset = $deployment->asset;

            // If deleted deployment was active, release the asset back to available
            if ($deployment->status !== 'returned' && $asset && $asset->status === 'deployed') {
                $asset->update(['status' => 'available']);
            }

            // Record deletion in AuditTrailService before removing the deployment
            AuditTrailService::log('deleted', $deployment, "Deployment record #{$deployment->id} removed.");
            $deployment->delete();
        });

        // Redirect back to deployment.index with deletion confirmation
        return redirect()->route('deployment.index')
            ->with('success', 'Deployment record successfully deleted!');
    }
}
