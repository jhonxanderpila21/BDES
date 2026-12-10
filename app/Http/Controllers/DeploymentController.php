<?php

namespace App\Http\Controllers;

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

class DeploymentController extends Controller
{
    /**
     * Display a listing of deployments and returns.
     */
    public function index(Request $request)
    {
        $query = Deployment::with([
            'asset.category',
            'asset.type',
            'returnRecord.receivedByUser',
            'approvedByUser',
            'user',
            'receipts',
        ]);

        // Search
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

        // Filter by Status
        if ($statuses = $this->filterValues($request, 'status')) {
            $allowed = array_values(array_intersect($statuses, ['active', 'pending_return', 'returned']));
            if (!empty($allowed)) {
                $query->whereIn('status', $allowed);
            }
        }

        $deployments = $query->orderBy('id', 'asc')->paginate(10)->withQueryString();

        // Status counts for summary metric cards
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

        // Active deployments for quick return modal
        $activeDeployments = Deployment::with(['asset.category', 'asset.type', 'approvedByUser'])
            ->where('status', '!=', 'returned')
            ->orderBy('id', 'asc')
            ->get();

        $locations = Location::orderBy('name')->get();
        $users = User::orderBy('name')->get();
        $maintenanceUsers = User::where('is_active', true)
            ->whereNotIn('role', ['administrator', 'admin', 'viewer', 'staff'])
            ->orderBy('name')
            ->get();
        $receiverUsers = User::where('is_active', true)
            ->whereNotIn('role', ['viewer', 'staff'])
            ->orderBy('name')
            ->get();

        return view('asset-operations.deployment.index', compact(
            'deployments',
            'statusCounts',
            'availableAssets',
            'activeDeployments',
            'locations',
            'users',
            'maintenanceUsers',
            'receiverUsers'
        ));
    }

    /**
     * Display the complete Deployment & Return History event log.
     */
    public function history(Request $request)
    {
        $search    = trim((string) $request->get('search', ''));
        $eventType = $request->get('event_type', 'all'); // all, deployed, returned, overdue
        $dateFrom  = $request->get('date_from');
        $dateTo    = $request->get('date_to');

        $deployments = Deployment::with(['asset.category', 'approvedByUser'])->get();
        $returns     = AssetReturn::with(['asset.category', 'deployment', 'receivedByUser'])
            ->where(fn ($q) => $q->whereNull('deployment_id')->orWhereHas('deployment'))
            ->get();

        $events = collect();

        // 1. Build "Deployed" history entries
        foreach ($deployments as $dep) {
            $eventTimestamp = $dep->created_at ?? ($dep->deployment_date ? $dep->deployment_date->copy()->startOfDay() : now());
            $opDate         = $dep->deployment_date ?? $eventTimestamp;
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

        $summary = [
            'total_events' => $events->count(),
            'deployments'  => $deployments->count(),
            'returns'      => $returns->count(),
            'overdue'      => $deployments->filter(fn ($d) => $d->isOverdue())->count(),
        ];

        // Apply filters
        if ($eventType === 'deployed') {
            $events = $events->where('event_type', 'deployed');
        } elseif ($eventType === 'returned') {
            $events = $events->where('event_type', 'returned');
        } elseif ($eventType === 'overdue') {
            $events = $events->where('is_overdue', true);
        }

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

        if (!empty($dateFrom)) {
            $from = \Carbon\Carbon::parse($dateFrom)->startOfDay();
            $events = $events->filter(fn ($e) => $e['operation_date'] && \Carbon\Carbon::parse($e['operation_date'])->gte($from));
        }

        if (!empty($dateTo)) {
            $to = \Carbon\Carbon::parse($dateTo)->endOfDay();
            $events = $events->filter(fn ($e) => $e['operation_date'] && \Carbon\Carbon::parse($e['operation_date'])->lte($to));
        }

        // Sort newest activity at the very top (so newly deployed or newly returned items appear first)
        $sorted = $events->sortByDesc(fn ($e) => $e['logged_at']->getTimestamp())->values();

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

        return view('asset-operations.deployment.history', compact('history', 'summary', 'eventType'));
    }

    /**
     * Authorize that the current user can manage deployments.
     */
    protected function authorizeEditor(Request $request): void
    {
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }
    }

    /**
     * Show the form for creating a new deployment (redirect to index for modal).
     */
    public function create(Request $request)
    {
        $this->authorizeEditor($request);

        return redirect()->route('deployment.index');
    }

    /**
     * Display the specified deployment.
     */
    public function show(Request $request, Deployment $deployment)
    {
        $deployment->load([
            'asset.category',
            'asset.type',
            'returnRecord.receivedByUser',
            'approvedByUser',
            'user',
            'receipts',
        ]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json($deployment);
        }

        return redirect()->route('deployment.index', [
            'search' => $deployment->asset->code ?? $deployment->destination,
        ]);
    }

    /**
     * Show the form for editing the specified deployment (redirect to index for modal).
     */
    public function edit(Request $request, Deployment $deployment)
    {
        $this->authorizeEditor($request);

        return redirect()->route('deployment.index');
    }

    /**
     * Store a newly created deployment.
     */
    public function store(Request $request)
    {
        $this->authorizeEditor($request);
        Gate::authorize('create', Deployment::class);

        // Normalize text inputs
        $input = $request->all();
        foreach (['destination', 'assigned_team', 'responsible_person', 'purpose', 'borrower_name', 'borrower_contact', 'borrower_address', 'borrower_id_type', 'borrower_id_number'] as $f) {
            if (isset($input[$f])) {
                $input[$f] = strip_tags(trim($input[$f]));
            }
        }
        $request->merge($input);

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

        $messages = array_merge([
            'asset_id.exists' => 'The selected asset is either not found or already deployed/unavailable.',
            'expected_return_date.after_or_equal' => 'The expected return date must be on or after the deployment date.',
        ], \App\Services\ReceiptService::messages());

        $validated = $request->validate($rules, $messages);
        unset($validated['receipts'], $validated['receipt_reference_number']);

        $validated['status'] = 'active';
        $validated['borrower_type'] = $validated['borrower_type'] ?? 'personnel';

        if ($validated['borrower_type'] === 'resident' && !empty($validated['borrower_name'])) {
            $validated['responsible_person'] = $validated['borrower_name'];
            $validated['assigned_team'] = 'Resident Borrower';
        }

        if (empty($validated['approved_by'])) {
            $validated['approved_by'] = auth()->id();
        }
        if (empty($validated['responsible_person'])) {
            $validated['responsible_person'] = !empty($validated['assigned_team']) ? $validated['assigned_team'] : (auth()->user()?->name ?? 'Field Response Team');
        }

        DB::transaction(function () use ($validated, $request) {
            $asset = Asset::find($validated['asset_id']);
            if (empty($validated['condition_before']) && $asset) {
                $validated['condition_before'] = $asset->condition;
            }

            $deployment = Deployment::create($validated);
            \App\Services\ReceiptService::attachFromRequest($deployment, $request);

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

            AuditTrailService::log(
                'created',
                $deployment,
                "Asset [{$asset?->code}] deployed to [{$deployment->destination}]. Assigned custodian: {$deployment->responsible_person}.",
                null,
                $deployment->only(['asset_id', 'destination', 'responsible_person', 'deployment_date', 'expected_return_date'])
            );
        });

        return redirect()->route('deployment.index')
            ->with('success', 'Asset deployment successfully created!');
    }

    /**
     * Record a return for an existing deployment.
     */
    public function returnAsset(Request $request, Deployment $deployment)
    {
        $this->authorizeEditor($request);
        Gate::authorize('return', $deployment);

        // Normalize text inputs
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

        $depDate = $deployment->deployment_date ? \Carbon\Carbon::parse($deployment->deployment_date)->toDateString() : null;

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

        $messages = array_merge([
            'return_date.after_or_equal' => "The return date cannot precede the deployment date ({$depDate}).",
        ], \App\Services\ReceiptService::messages());

        $validated = $request->validate($rules, $messages);
        unset($validated['receipts'], $validated['receipt_reference_number']);

        if (empty($validated['received_by'])) {
            $validated['received_by'] = auth()->id();
        }
        if (empty($validated['returned_by'])) {
            $validated['returned_by'] = $deployment->responsible_person ?? ($deployment->assigned_team ?? auth()->user()?->name);
        }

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

            \App\Services\ReceiptService::attachFromRequest($deployment, $request);

            // Transition deployment status to returned
            $deployment->update(['status' => 'returned']);

            // Update asset status and condition
            $asset = $deployment->asset;
            if ($asset) {
                $newAssetStatus = match ($validated['condition']) {
                    'fair'  => 'under_maintenance',
                    'poor'  => 'out_of_service',
                    default => 'available',
                };
                $asset->status = $newAssetStatus;
                $asset->condition = $validated['condition'];

                // Sync location if matched
                if (!empty($validated['actual_location'])) {
                    $matchedLocation = Location::where('name', $validated['actual_location'])->first();
                    if ($matchedLocation) {
                        $asset->location_id = $matchedLocation->id;
                    }
                }

                $asset->save();

                AuditTrailService::log(
                    'status_changed',
                    $asset,
                    "Asset returned from deployment to [{$deployment->destination}]. Post-operation condition: [{$validated['condition']}]. Returned to: " . ($validated['actual_location'] ?? 'Station'),
                    ['status' => 'deployed'],
                    ['status' => $newAssetStatus, 'condition' => $asset->condition]
                );
            }

            AuditTrailService::log(
                'created',
                $returnRecord,
                "Return custody verified for deployment #{$deployment->id}. Condition: {$validated['condition']}.",
                null,
                $returnRecord->toArray()
            );
        });

        return redirect()->route('deployment.index')
            ->with('success', 'Asset return successfully recorded and inventory status updated!');
    }

    /**
     * Update the specified deployment.
     */
    public function update(Request $request, Deployment $deployment)
    {
        $this->authorizeEditor($request);
        Gate::authorize('update', $deployment);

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

        DB::transaction(function () use ($validated, $deployment, $request) {
            $deployment->update($validated);
            \App\Services\ReceiptService::attachFromRequest($deployment, $request);

            AuditTrailService::log('updated', $deployment, "Deployment #{$deployment->id} details updated.");
        });

        return redirect()->route('deployment.index')
            ->with('success', 'Deployment details successfully updated!');
    }

    /**
     * Remove the specified deployment.
     */
    public function destroy(Deployment $deployment)
    {
        $this->authorizeEditor(request());
        Gate::authorize('delete', $deployment);

        DB::transaction(function () use ($deployment) {
            $asset = $deployment->asset;

            // If deleted deployment was active, release the asset back to available
            if ($deployment->status !== 'returned' && $asset && $asset->status === 'deployed') {
                $asset->update(['status' => 'available']);
            }

            AuditTrailService::log('deleted', $deployment, "Deployment record #{$deployment->id} removed.");
            $deployment->delete();
        });

        return redirect()->route('deployment.index')
            ->with('success', 'Deployment record successfully deleted!');
    }
}
