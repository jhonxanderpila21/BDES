<?php

// Declare the controller namespace under App\Http\Controllers
namespace App\Http\Controllers;

// Import OperationalRequirement and AssetType models alongside Request
use App\Models\OperationalRequirement;
use App\Models\AssetType;
use Illuminate\Http\Request;

/**
 * Resource & stock operations controller for Operational Requirements (routes/web.php: operational-requirements.*).
 * Combines warehouse consumables (OperationalRequirement) and equipment supply needs (AssetNeed) into a unified UI,
 * and handles stock creation, updates, deletion, refills (with restock logs/receipts), and consumption.
 */
class OperationalRequirementController extends Controller
{
    /**
     * Display the Operational Requirements & Equipment Needs page.
     * Handles GET /operational-requirements (route 'operational-requirements.index') and also serves asset-needs.* when routed there.
     */
    public function index(Request $request)
    {
        // Resolve the active tab ('all', 'requirements', or 'needs'), defaulting to 'needs' on asset-needs.* routes
        $activeTab = $request->get('tab');
        if (!$activeTab) {
            $activeTab = $request->routeIs('asset-needs.*') ? 'needs' : 'all';
        }
        // Whitelist valid tab identifiers to prevent invalid states
        if (!in_array($activeTab, ['all', 'requirements', 'needs'], true)) {
            $activeTab = 'all';
        }

        // 1. Warehouse Consumables & Operational Requirements Query
        // Eager-load associated assetType (plus its assets and their location names) and restock history
        $reqQuery = OperationalRequirement::with([
            'assetType.assets' => function ($q) {
                $q->select('id', 'name', 'code', 'type_id', 'location_id', 'status', 'condition')
                  ->with('location:id,name');
            },
            'restocks',
        ]);

        // Apply text search to requirements when viewing the 'all' or 'requirements' tab
        if ($request->filled('search') && ($activeTab === 'all' || $activeTab === 'requirements')) {
            $search = $request->search;
            $reqQuery->where(function ($q) use ($search) {
                $q->where('requirement_type', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%")
                  ->orWhereHas('assetType', function ($tq) use ($search) {
                      $tq->where('name', 'like', "%{$search}%");
                  });
            });
        }

        // Filter requirements by selected asset_type_id values via Controller::filterValues()
        if (($assetTypeIds = $this->filterValues($request, 'asset_type_id')) && ($activeTab === 'all' || $activeTab === 'requirements')) {
            $reqQuery->whereIn('asset_type_id', $assetTypeIds);
        }

        // Filter requirements by computed stock level status (out_of_stock, low, adequate) or quick 'low' flag
        if (($statuses = $this->filterValues($request, 'status')) && ($activeTab === 'all' || $activeTab === 'requirements')) {
            $reqQuery->where(function ($q) use ($statuses) {
                foreach ($statuses as $st) {
                    if ($st === 'out_of_stock') {
                        $q->orWhere('current_level', '<=', 0);
                    } elseif ($st === 'low') {
                        $q->orWhereColumn('current_level', '<=', 'minimum_level');
                    } elseif ($st === 'adequate') {
                        $q->orWhereColumn('current_level', '>', 'minimum_level');
                    }
                }
            });
        } elseif ($request->boolean('low') && ($activeTab === 'all' || $activeTab === 'requirements')) {
            $reqQuery->whereColumn('current_level', '<=', 'minimum_level');
        }

        // Paginate requirements alphabetically (10 per page using dedicated 'requirements_page' cursor)
        $requirements = $reqQuery->orderBy('requirement_type', 'asc')->paginate(10, ['*'], 'requirements_page')->withQueryString();
        // Load AssetType options for dropdowns, excluding Fire Extinguishers which are managed separately
        $assetTypes = AssetType::where('name', 'not like', '%Fire Extinguisher%')->orderBy('name')->get();

        // 2. Equipment Supply Needs & Allocations Query
        $needsQuery = \App\Models\AssetNeed::with(['asset.type', 'asset.location']);

        // Apply text search to asset needs when viewing the 'all' or 'needs' tab
        if ($request->filled('search') && ($activeTab === 'all' || $activeTab === 'needs')) {
            $search = $request->search;
            $needsQuery->where(function ($q) use ($search) {
                $q->where('requirement', 'like', "%{$search}%")
                  ->orWhere('asset_type', 'like', "%{$search}%")
                  ->orWhereHas('asset', function ($aq) use ($search) {
                      $aq->where('name', 'like', "%{$search}%")
                         ->orWhere('code', 'like', "%{$search}%");
                  });
            });
        }

        // Filter asset needs by asset_type string values
        if (($needTypes = $this->filterValues($request, 'asset_type')) && ($activeTab === 'all' || $activeTab === 'needs')) {
            $needsQuery->whereIn('asset_type', $needTypes);
        }

        // Filter asset needs by measurement unit
        if (($units = $this->filterValues($request, 'unit')) && ($activeTab === 'all' || $activeTab === 'needs')) {
            $needsQuery->whereIn('unit', $units);
        }

        // Filter asset needs by stock depletion/attention status or exact status string
        if (($statuses = $this->filterValues($request, 'status')) && ($activeTab === 'all' || $activeTab === 'needs')) {
            $needsQuery->where(function ($q) use ($statuses) {
                foreach ($statuses as $st) {
                    if ($st === 'out_of_stock') {
                        $q->orWhere('current_level', '<=', 0);
                    } elseif ($st === 'attention' || $st === 'low') {
                        $q->orWhereIn('status', ['Requires Maintenance', 'Under Maintenance']);
                    } else {
                        $q->orWhere('status', $st);
                    }
                }
            });
        } elseif ($request->boolean('low') && ($activeTab === 'all' || $activeTab === 'needs')) {
            $needsQuery->whereIn('status', ['Requires Maintenance', 'Under Maintenance']);
        }

        // Paginate asset needs alphabetically using dedicated 'needs_page' cursor
        $assetNeeds = $needsQuery->orderBy('requirement', 'asc')->paginate(10, ['*'], 'needs_page')->withQueryString();
        // Prepare distinct filter dropdown lists and reference assets (excluding Fire Extinguishers)
        $needAssetTypes = \App\Models\AssetNeed::select('asset_type')->distinct()->orderBy('asset_type')->pluck('asset_type');
        $units = collect(\App\Services\AssetNeedStatusService::units())->sort()->values()->all();
        $statuses = collect(\App\Services\AssetNeedStatusService::statuses())->sort()->values()->all();
        $assets = \App\Models\Asset::with('type')
            ->whereDoesntHave('type', function ($q) {
                $q->where('name', 'like', '%Fire Extinguisher%');
            })
            ->where('name', 'not like', '%Fire Extinguisher%')
            ->orderBy('name')
            ->get();

        // Build unified merged items collection combining OperationalRequirement and AssetNeed rows for the 'all' tab
        $mergedCollection = collect();

        // Normalize each OperationalRequirement row into a standardized object
        foreach ($requirements as $r) {
            $reqStatus = (float) $r->current_level <= 0
                ? 'Out of Stock'
                : ($r->isLowStock() ? 'Low Stock' : 'In Stock');

            $mergedCollection->push((object)[
                'id'               => $r->id,
                'source'           => 'requirement',
                'name'             => $r->requirement_type,
                'description'      => $r->description,
                'equipment_name'   => $r->assetType ? $r->assetType->name : 'General / Multi-Use',
                'current_level'    => (float) $r->current_level,
                'maximum_capacity' => (float) $r->maximum_capacity,
                'minimum_level'    => (float) $r->minimum_level,
                'unit'             => $r->unit,
                'is_low_stock'     => $r->isLowStock(),
                'status'           => $reqStatus,
                'raw_model'        => $r,
                'created_at'       => $r->created_at,
            ]);
        }

        // Normalize each AssetNeed row into the same standardized object shape
        foreach ($assetNeeds as $n) {
            $isLow = $n->isCritical() || in_array($n->status, ['Requires Maintenance', 'Under Maintenance']);
            $needStatus = (float) $n->current_level <= 0
                ? 'Out of Stock'
                : ($n->status ?: ($isLow ? 'Requires Refill' : 'Monitoring Only'));

            $mergedCollection->push((object)[
                'id'               => $n->id,
                'source'           => 'need',
                'name'             => $n->requirement,
                'description'      => '',
                'equipment_name'   => $n->asset ? $n->asset->name : ($n->asset_type ?: 'General'),
                'current_level'    => (float) $n->current_level,
                'maximum_capacity' => (float) $n->maximum_capacity,
                'minimum_level'    => (float) $n->minimum_level,
                'unit'             => $n->unit,
                'is_low_stock'     => $isLow,
                'status'           => $needStatus,
                'raw_model'        => $n,
                'created_at'       => $n->created_at,
            ]);
        }

        // Sort the combined collection alphabetically (case-insensitive) by item name
        $sortedItems = $mergedCollection->sortBy(fn($item) => strtolower($item->name))->values();

        // Paginate unified list manually (15 rows per page)
        $page = (int) $request->get('page', 1);
        $perPage = 15;
        $items = new \Illuminate\Pagination\LengthAwarePaginator(
            $sortedItems->forPage($page, $perPage)->values(),
            $sortedItems->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        // Calculate KPI summary metrics matching Asset Registry structure across all stored requirements and needs
        $allRequirements = OperationalRequirement::all();
        $allNeeds = \App\Models\AssetNeed::all();

        // Aggregate overall counts, adequate stock counts, and low/attention alerts for top KPI cards
        $metrics = [
            'total_all'          => $allRequirements->count() + $allNeeds->count(),
            'total_requirements' => $allRequirements->count(),
            'adequate_stock'     => $allRequirements->filter(fn($r) => !$r->isLowStock())->count()
                                    + $allNeeds->where('status', 'Monitoring Only')->count(),
            'low_stock'          => $allRequirements->filter(fn($r) => $r->isLowStock())->count(),
            'total_needs'        => $allNeeds->count(),
            'needs_monitoring'   => $allNeeds->where('status', 'Monitoring Only')->count(),
            'needs_attention'    => $allNeeds->whereIn('status', ['Requires Maintenance', 'Under Maintenance'])->count(),
            'total_low_stock'    => $allRequirements->filter(fn($r) => $r->isLowStock())->count() + $allNeeds->whereIn('status', ['Requires Maintenance', 'Under Maintenance'])->count(),
        ];

        // Render resources/views/asset-management/operational-requirements/index.blade.php with all datasets
        return view('asset-management.operational-requirements.index', compact(
            'activeTab',
            'items',
            'requirements',
            'assetTypes',
            'assetNeeds',
            'needAssetTypes',
            'units',
            'statuses',
            'assets',
            'metrics'
        ));
    }

    /**
     * Redirect GET /operational-requirements/create (route 'operational-requirements.create') to the modal-driven index page.
     */
    public function create(Request $request)
    {
        // Ensure only operational editors can access the create route
        $this->authorizeEditor($request);

        return redirect()->route('operational-requirements.index');
    }

    /**
     * Guard mutating endpoints against read-only viewers and general staff accounts.
     */
    protected function authorizeEditor(Request $request): void
    {
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized. Operational editor permissions required.');
        }
    }

    /**
     * Store a newly created operational requirement with optional supporting receipts.
     * Handles POST /operational-requirements (route 'operational-requirements.store').
     */
    public function store(Request $request)
    {
        // Verify editor role permissions
        $this->authorizeEditor($request);

        // Normalize text and numeric inputs (strip HTML tags and remove formatting commas/spaces from numbers)
        $input = $request->all();
        if (isset($input['requirement_type'])) {
            $input['requirement_type'] = strip_tags(trim($input['requirement_type']));
        }
        if (isset($input['unit'])) {
            $input['unit'] = strip_tags(trim($input['unit']));
        }
        if (isset($input['description'])) {
            $input['description'] = strip_tags(trim($input['description']));
        }
        foreach (['current_level', 'maximum_capacity', 'minimum_level'] as $numField) {
            if (isset($input[$numField]) && is_string($input[$numField])) {
                $input[$numField] = trim(str_replace([',', ' '], '', $input[$numField]));
            }
        }
        // Merge cleaned values back into Request before running validation
        $request->merge($input);

        // Merge requirement capacity rules with shared ReceiptService upload/reference rules
        $rules = array_merge([
            'asset_type_id'    => 'nullable|exists:asset_types,id',
            'requirement_type' => 'required|string|max:255',
            'unit'             => 'required|string|max:50',
            'maximum_capacity' => 'required|numeric|min:0.01',
            'minimum_level'    => 'required|numeric|min:0|lt:maximum_capacity',
            'current_level'    => 'required|numeric|min:0|lte:maximum_capacity',
            'description'      => 'nullable|string',
        ], \App\Services\ReceiptService::rules());

        // Merge domain-specific threshold messages with ReceiptService messages
        $messages = array_merge([
            'minimum_level.lt'  => 'The minimum reserve level must be less than the maximum capacity.',
            'current_level.lte' => 'The current stock level cannot exceed the maximum capacity.',
        ], \App\Services\ReceiptService::messages());

        // Validate input and drop non-column receipt fields before mass assignment
        $validated = $request->validate($rules, $messages);
        unset($validated['receipts'], $validated['receipt_reference_number']);

        // Enforce business rule: disallow assigning operational requirements/refills to Fire Extinguisher types
        if (!empty($validated['asset_type_id'])) {
            $type = AssetType::find($validated['asset_type_id']);
            if ($type && str_contains(strtolower($type->name), 'fire extinguisher')) {
                return redirect()->route('operational-requirements.index')
                    ->withInput()
                    ->with('error', 'Fire extinguishers cannot have operational requirements or refills assigned.');
            }
        }
        // Also block fire extinguisher or ABC dry chemical keywords in requirement_type
        if (str_contains(strtolower($validated['requirement_type']), 'fire extinguisher') || str_contains(strtolower($validated['requirement_type']), 'abc dry chemical')) {
            return redirect()->route('operational-requirements.index')
                ->withInput()
                ->with('error', 'Fire extinguisher refills cannot be logged as operational requirements.');
        }

        // Persist the OperationalRequirement and attach any uploaded receipt documents
        $requirement = OperationalRequirement::create($validated);
        \App\Services\ReceiptService::attachFromRequest($requirement, $request);

        // Redirect back to the index page with a confirmation flash message
        return redirect()->route('operational-requirements.index')
            ->with('success', 'Operational requirement successfully created with supporting documents!');
    }

    /**
     * Display a specific operational requirement as JSON (for AJAX modals) or redirect to its filtered index view.
     * Handles GET /operational-requirements/{operational_requirement} (route 'operational-requirements.show').
     */
    public function show(Request $request, OperationalRequirement $operationalRequirement)
    {
        // Return JSON with assetType relation for AJAX modal fetches
        if ($request->wantsJson() || $request->ajax()) {
            return response()->json($operationalRequirement->load('assetType'));
        }

        // Redirect browser requests to the index filtered to this requirement and flag it for modal display
        return redirect()->route('operational-requirements.index', [
            'search' => $operationalRequirement->requirement_type,
            'view_requirement_id' => $operationalRequirement->id,
        ]);
    }

    /**
     * Redirect GET /operational-requirements/{id}/edit to the modal-driven index view.
     */
    public function edit(Request $request, OperationalRequirement $operationalRequirement)
    {
        // Verify editor role permissions
        $this->authorizeEditor($request);

        return redirect()->route('operational-requirements.index');
    }

    /**
     * Update an existing operational requirement's thresholds, stock level, or metadata.
     * Handles PUT/PATCH /operational-requirements/{operational_requirement} (route 'operational-requirements.update').
     */
    public function update(Request $request, OperationalRequirement $operationalRequirement)
    {
        // Verify editor role permissions
        $this->authorizeEditor($request);

        // Normalize text and numeric inputs prior to validation
        $input = $request->all();
        if (isset($input['requirement_type'])) {
            $input['requirement_type'] = strip_tags(trim($input['requirement_type']));
        }
        if (isset($input['unit'])) {
            $input['unit'] = strip_tags(trim($input['unit']));
        }
        if (isset($input['description'])) {
            $input['description'] = strip_tags(trim($input['description']));
        }
        foreach (['current_level', 'maximum_capacity', 'minimum_level'] as $numField) {
            if (isset($input[$numField]) && is_string($input[$numField])) {
                $input[$numField] = trim(str_replace([',', ' '], '', $input[$numField]));
            }
        }
        $request->merge($input);

        // Validate updated capacity and threshold constraints
        $validated = $request->validate([
            'asset_type_id'    => 'nullable|exists:asset_types,id',
            'requirement_type' => 'required|string|max:255',
            'unit'             => 'required|string|max:50',
            'maximum_capacity' => 'required|numeric|min:0.01',
            'minimum_level'    => 'required|numeric|min:0|lt:maximum_capacity',
            'current_level'    => 'required|numeric|min:0|lte:maximum_capacity',
            'description'      => 'nullable|string',
        ], [
            'minimum_level.lt'  => 'The minimum reserve level must be less than the maximum capacity.',
            'current_level.lte' => 'The current stock level cannot exceed the maximum capacity.',
        ]);

        // Re-enforce fire extinguisher exclusion rules on updates
        if (!empty($validated['asset_type_id'])) {
            $type = AssetType::find($validated['asset_type_id']);
            if ($type && str_contains(strtolower($type->name), 'fire extinguisher')) {
                return redirect()->route('operational-requirements.index')
                    ->withInput()
                    ->with('error', 'Fire extinguishers cannot have operational requirements or refills assigned.');
            }
        }
        if (str_contains(strtolower($validated['requirement_type']), 'fire extinguisher') || str_contains(strtolower($validated['requirement_type']), 'abc dry chemical')) {
            return redirect()->route('operational-requirements.index')
                ->withInput()
                ->with('error', 'Fire extinguisher refills cannot be logged as operational requirements.');
        }

        // Apply updates to the OperationalRequirement record
        $operationalRequirement->update($validated);

        // Redirect back with confirmation flash message
        return redirect()->route('operational-requirements.index')
            ->with('success', 'Operational requirement successfully updated!');
    }

    /**
     * Delete an operational requirement record.
     * Handles DELETE /operational-requirements/{operational_requirement} (route 'operational-requirements.destroy').
     */
    public function destroy(Request $request, OperationalRequirement $operationalRequirement)
    {
        // Verify editor role permissions
        $this->authorizeEditor($request);

        // Delete the record from storage
        $operationalRequirement->delete();

        // Redirect back with confirmation banner
        return redirect()->route('operational-requirements.index')
            ->with('success', 'Operational requirement successfully deleted!');
    }

    /**
     * Record a restock/refill transaction, attach optional cost receipts, and increment current_level.
     * Handles POST /operational-requirements/{operationalRequirement}/refill (route 'operational-requirements.refill').
     */
    public function refill(Request $request, OperationalRequirement $operationalRequirement)
    {
        // Verify editor role permissions
        $this->authorizeEditor($request);

        // Prevent staff from logging refills on fire extinguisher items
        $operationalRequirement->load('assetType');
        $typeName = strtolower($operationalRequirement->assetType->name ?? '');
        $reqName = strtolower($operationalRequirement->requirement_type ?? '');
        if (str_contains($typeName, 'fire extinguisher') || str_contains($reqName, 'fire extinguisher') || str_contains($reqName, 'abc dry chemical')) {
            return redirect()->route('operational-requirements.index')
                ->with('error', 'Fire extinguishers cannot be refilled by barangay staff.');
        }

        // Strip formatting commas/spaces from amount and unit_cost strings before numeric validation
        if ($request->has('amount') && is_string($request->amount)) {
            $request->merge(['amount' => trim(str_replace([',', ' '], '', $request->amount))]);
        }
        if ($request->has('unit_cost') && is_string($request->unit_cost)) {
            $request->merge(['unit_cost' => trim(str_replace([',', ' '], '', $request->unit_cost))]);
        }

        // Validate refill quantity, optional cost/supplier/notes, and ReceiptService proof attachments
        $rules = array_merge([
            'amount' => 'required|numeric|min:0.01',
            'unit_cost' => 'nullable|numeric|min:0',
            'supplier' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:1000',
        ], \App\Services\ReceiptService::rules());

        $validated = $request->validate($rules, \App\Services\ReceiptService::messages());

        // Compute total restock expenditure from quantity and unit cost
        $qty = (float) $validated['amount'];
        $unitCost = (float) ($validated['unit_cost'] ?? 0);
        $totalCost = $qty * $unitCost;

        // Log the restock financial transaction in OperationalRequirementRestock (also feeds ExpenseLedgerService)
        $restock = \App\Models\OperationalRequirementRestock::create([
            'operational_requirement_id' => $operationalRequirement->id,
            'quantity' => $qty,
            'unit_cost' => $unitCost,
            'total_cost' => $totalCost,
            'restocked_at' => now()->toDateString(),
            'supplier' => $validated['supplier'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'recorded_by' => auth()->id(),
        ]);

        // Attach uploaded receipt documents to the restock record via ReceiptService
        \App\Services\ReceiptService::attachFromRequest($restock, $request);

        // Increment the operational requirement's current_level via model helper
        $operationalRequirement->refill($qty);

        // Redirect back showing the updated stock balance
        return redirect()->route('operational-requirements.index')
            ->with('success', "Added {$qty} {$operationalRequirement->unit} to {$operationalRequirement->requirement_type}. Current balance: {$operationalRequirement->fresh()->current_level} {$operationalRequirement->unit}.");
    }

    /**
     * Deduct consumed quantity from an operational requirement's current stock level.
     * Handles POST /operational-requirements/{operationalRequirement}/consume (route 'operational-requirements.consume').
     */
    public function consume(Request $request, OperationalRequirement $operationalRequirement)
    {
        // Verify editor role permissions
        $this->authorizeEditor($request);

        // Strip formatting commas/spaces from the consumed amount string
        if ($request->has('amount') && is_string($request->amount)) {
            $request->merge(['amount' => trim(str_replace([',', ' '], '', $request->amount))]);
        }

        // Validate that a positive numeric consumption amount was submitted
        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
        ]);

        // Decrement the stock level via OperationalRequirement::consume()
        $operationalRequirement->consume((float) $validated['amount']);

        // Redirect back displaying the remaining stock balance
        return redirect()->route('operational-requirements.index')
            ->with('success', "Consumed from {$operationalRequirement->requirement_type}. Remaining balance: {$operationalRequirement->fresh()->current_level} {$operationalRequirement->unit}.");
    }
}
