<?php

// Declare the root HTTP controllers namespace mapped in routes/web.php.
namespace App\Http\Controllers;

// Import Asset model (app/Models/Asset.php) representing primary inventory equipment records.
use App\Models\Asset;
// Import AssetCategory model (app/Models/AssetCategory.php) for categorizing assets and rendering the categories tab.
use App\Models\AssetCategory;
// Import AssetType model (app/Models/AssetType.php) for equipment sub-types and rendering the types tab.
use App\Models\AssetType;
// Import Location model (app/Models/Location.php) for station/storage location dropdowns and relationships.
use App\Models\Location;
// Import AssetLifecycleService (app/Services/AssetLifecycleService.php) to enforce valid status transitions, retirement, and safe delete/retire rules.
use App\Services\AssetLifecycleService;
// Import AuditTrailService (app/Services/AuditTrailService.php) to log asset creation, profile updates, and lifecycle events.
use App\Services\AuditTrailService;
// Import PhilippineAccountingStandardService (app/Services/PhilippineAccountingStandardService.php) for COA Circular 2022-004 capitalization threshold & residual rate rules.
use App\Services\PhilippineAccountingStandardService;
// Import ReceiptService (app/Services/ReceiptService.php) to validate and attach purchase receipt files across newly registered assets.
use App\Services\ReceiptService;
// Import SkuGenerator (app/Services/SkuGenerator.php) to generate unique sequential SKU codes in batches.
use App\Services\SkuGenerator;
// Import Request to read HTTP query parameters, filters, and form submissions.
use Illuminate\Http\Request;
// Import DB facade to wrap multi-unit registration and updates inside atomic database transactions.
use Illuminate\Support\Facades\DB;
// Import Gate facade to authorize controller actions against App\Policies\AssetPolicy.
use Illuminate\Support\Facades\Gate;
// Import Str helper (available for string utilities).
use Illuminate\Support\Str;
// Import ValidationException to surface invalid lifecycle status transitions on the 'status' form field.
use Illuminate\Validation\ValidationException;
// Import StreamedResponse for streaming large CSV asset inventory exports.
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Central controller for the Asset Registry hub (CRUD, 360-degree asset profile, search, lifecycle retirement, and CSV export).
 * Connected to `assets.*` routes in routes/web.php, AssetPolicy, lifecycle/COA/SKU/audit/receipt services, and resources/views/asset-management/assets/*.
 */
class AssetController extends Controller
{
    /**
     * Display a unified listing of assets, categories, and types.
     * Invoked by GET /assets (`assets.index`), and delegated to by AssetCategoryController::index and AssetTypeController::index.
     */
    public function index(Request $request)
    {
        // Sync Asset Registry availability directly with real active deployments
        $activeDeployedAssetIds = \App\Models\Deployment::whereIn('status', ['active', 'pending_return'])
            ->pluck('asset_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        // Ensure assets with an active or pending-return deployment are marked 'deployed' (unless poor, lost, or retired).
        if (!empty($activeDeployedAssetIds)) {
            Asset::whereIn('id', $activeDeployedAssetIds)
                ->where('condition', '!=', 'poor')
                ->whereNotIn('status', ['deployed', 'lost', 'retired'])
                ->update(['status' => 'deployed']);
        }

        // Poor condition assets can never be Available or Deployed in Field
        Asset::where('condition', 'poor')
            ->whereIn('status', ['available', 'deployed'])
            ->update(['status' => 'out_of_service']);

        // Release any asset stuck in 'deployed' status when it has no active deployment
        $staleDeployedQuery = Asset::where('status', 'deployed');
        if (!empty($activeDeployedAssetIds)) {
            $staleDeployedQuery->whereNotIn('id', $activeDeployedAssetIds);
        }
        // Derive the restored status from each stale asset's current physical condition and save quietly without triggering model events.
        foreach ($staleDeployedQuery->get() as $staleAsset) {
            $staleAsset->status = match ($staleAsset->condition) {
                'fair'  => 'under_maintenance',
                'poor'  => 'out_of_service',
                default => 'available',
            };
            $staleAsset->saveQuietly();
        }

        // Determine which tab is active in the unified Assets hub ('assets' or 'categories'); fall back to 'assets' for unknown values.
        $activeTab = $request->get('tab', 'assets');
        if (!in_array($activeTab, ['assets', 'categories'], true)) {
            $activeTab = 'assets';
        }

        // Enterprise KPI metrics displayed in summary cards at the top of the Assets hub.
        $metrics = [
            'total_assets'              => Asset::count(), // Total registered assets across all statuses.
            'available_assets'          => Asset::where('status', 'available')->count(), // Assets ready for deployment.
            'deployed_assets'           => Asset::where('status', 'deployed')->count(), // Assets currently deployed in the field.
            'under_maintenance_assets'  => Asset::where('status', 'under_maintenance')->count(), // Assets undergoing repair or maintenance.
            'out_of_service_assets'     => Asset::where('status', 'out_of_service')->count(), // Assets unusable due to poor condition.
            'lost_assets'               => Asset::where('status', 'lost')->count(), // Assets reported lost.
            'retired_assets'            => Asset::where('status', 'retired')->count(), // Formally decommissioned/retired assets.
            'total_acquisition_cost'    => Asset::sum('acquisition_cost') ?? 0, // Aggregate historical acquisition value.
            'total_categories'          => AssetCategory::count(), // Total asset categories.
            'total_types'               => AssetType::count(), // Total asset types.
        ];

        // Dropdown reference datasets for filter bars and Add/Edit Asset modals.
        $categories = AssetCategory::orderBy('name')->get();
        $types = AssetType::orderBy('name')->get();
        $locations = Location::orderBy('name')->get();

        // 1. Assets Inventory Tab Data with eager-loaded relationships to prevent N+1 queries.
        $assetsQuery = Asset::with(['category', 'type', 'location', 'retiredBy']);

        // Apply keyword search on the Assets tab across SKU code, name, serial number, and manufacturer.
        if ($request->filled('search') && $activeTab === 'assets') {
            $search = $request->search;
            $assetsQuery->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                  ->orWhere('name', 'like', "%{$search}%")
                  ->orWhere('serial_number', 'like', "%{$search}%")
                  ->orWhere('manufacturer', 'like', "%{$search}%");
            });
        }
        // Apply multi-value category filter via Controller::filterValues().
        if ($vals = $this->filterValues($request, 'category_id')) {
            $assetsQuery->whereIn('category_id', $vals);
        }
        // Apply multi-value asset type filter.
        if ($vals = $this->filterValues($request, 'type_id')) {
            $assetsQuery->whereIn('type_id', $vals);
        }
        // Apply multi-value storage/station location filter.
        if ($vals = $this->filterValues($request, 'location_id')) {
            $assetsQuery->whereIn('location_id', $vals);
        }
        // Apply multi-value physical condition filter.
        if ($vals = $this->filterValues($request, 'condition')) {
            $assetsQuery->whereIn('condition', $vals);
        }
        // Apply multi-value lifecycle status filter when viewing the Assets tab.
        if (($vals = $this->filterValues($request, 'status')) && $activeTab === 'assets') {
            $assetsQuery->whereIn('status', $vals);
        }

        // Sorting: restrict sort column against an allowlist to prevent SQL injection.
        $allowedSorts = ['id', 'code', 'name', 'purchase_date', 'condition', 'status', 'acquisition_cost'];
        $sortBy = in_array($request->get('sort_by'), $allowedSorts, true) ? $request->get('sort_by') : 'id';
        $sortDir = strtolower($request->get('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        // Paginate 10 assets per page using a dedicated 'assets_page' parameter so tab paginators do not collide.
        $assets = $assetsQuery->orderBy($sortBy, $sortDir)->paginate(10, ['*'], 'assets_page')->withQueryString();

        // 2. Asset Categories Tab Data with nested assets summary and available-asset counts.
        $categoriesQuery = AssetCategory::with([
            'assets' => function ($q) {
                $q->select('id', 'name', 'code', 'category_id', 'type_id', 'location_id', 'status', 'condition', 'acquisition_cost')
                  ->with(['type:id,name', 'location:id,name']);
            }
        ])->withCount([
            'assets',
            'assets as available_assets_count' => function ($q) {
                $q->where('status', 'available');
            }
        ]);
        // Filter categories by name or description when searching inside the Categories tab.
        if ($request->filled('search') && $activeTab === 'categories') {
            $search = $request->search;
            $categoriesQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }
        // Filter categories by status when viewing the Categories tab.
        if ($request->filled('status') && $activeTab === 'categories') {
            $categoriesQuery->where('status', $request->status);
        }
        // Paginate categories using a separate 'categories_page' query key.
        $categoriesList = $categoriesQuery->orderBy('name')->paginate(10, ['*'], 'categories_page')->withQueryString();

        // 3. Asset Types Tab Data (used when AssetTypeController delegates or types dataset is rendered).
        $typesQuery = AssetType::with([
            'category',
            'assets' => function ($q) {
                $q->select('id', 'name', 'code', 'category_id', 'type_id', 'location_id', 'status', 'condition', 'acquisition_cost')
                  ->with(['category:id,name', 'location:id,name']);
            }
        ])->withCount([
            'assets',
            'assets as available_assets_count' => function ($q) {
                $q->where('status', 'available');
            }
        ]);
        // Filter asset types by type name or parent category name when viewing the Types tab.
        if ($request->filled('search') && $activeTab === 'types') {
            $search = $request->search;
            $typesQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhereHas('category', function ($catQ) use ($search) {
                      $catQ->where('name', 'like', "%{$search}%");
                  });
            });
        }
        // Filter asset types by parent category_id on the Types tab.
        if ($request->filled('category_id') && $activeTab === 'types') {
            $typesQuery->where('category_id', $request->category_id);
        }
        // Paginate asset types using the 'types_page' query key.
        $typesList = $typesQuery->orderBy('name')->paginate(10, ['*'], 'types_page')->withQueryString();

        // Render resources/views/asset-management/assets/index.blade.php with all tab datasets and metrics.
        return view('asset-management.assets.index', compact(
            'activeTab',
            'metrics',
            'assets',
            'categories',
            'types',
            'locations',
            'categoriesList',
            'typesList',
            'sortBy',
            'sortDir'
        ));
    }

    /**
     * Show the form for creating a new asset.
     * Invoked by GET /assets/create (`assets.create` in routes/web.php); redirects because creation uses a modal on index.
     */
    public function create()
    {
        // Authorize against AssetPolicy::create().
        Gate::authorize('create', Asset::class);

        // Redirect to the Assets tab on the main index view.
        return redirect()->route('assets.index', ['tab' => 'assets']);
    }

    /**
     * Store a newly created asset in storage.
     * Invoked by POST /assets (`assets.store` in routes/web.php); supports batch quantity registration with auto SKU generation.
     */
    public function store(Request $request)
    {
        // Enforce AssetPolicy::create() before processing input.
        Gate::authorize('create', Asset::class);

        // Normalize inputs to get expected values (strip HTML tags, trim whitespace, uppercase serials, strip currency formatting).
        $input = $request->all();
        if (isset($input['name'])) {
            $input['name'] = strip_tags(trim($input['name']));
        }
        if (isset($input['serial_number'])) {
            $input['serial_number'] = strtoupper(trim(strip_tags($input['serial_number'])));
        }
        if (isset($input['manufacturer'])) {
            $input['manufacturer'] = strip_tags(trim($input['manufacturer']));
        }
        if (isset($input['acquisition_cost']) && is_string($input['acquisition_cost'])) {
            // Remove commas, currency symbols, and spaces from acquisition_cost input.
            $input['acquisition_cost'] = trim(str_replace([',', '₱', '$', 'PHP', ' '], '', $input['acquisition_cost']));
            if ($input['acquisition_cost'] === '') {
                $input['acquisition_cost'] = null;
            }
        }
        if (isset($input['notes'])) {
            $input['notes'] = strip_tags(trim($input['notes']));
        }
        if (isset($input['condition']) && strtolower((string) $input['condition']) === 'excellent') {
            $input['condition'] = 'good';
        }
        // Merge sanitized values back onto the request before validation.
        $request->merge($input);

        // Determine whether acquisition_cost meets the ₱50,000.00 COA PPE capitalization threshold requiring useful_life_years.
        $costNumeric = isset($input['acquisition_cost']) && is_numeric($input['acquisition_cost'])
            ? (float) $input['acquisition_cost']
            : 0.0;
        $requiresLifespan = $costNumeric >= PhilippineAccountingStandardService::CAPITALIZATION_THRESHOLD;

        // Combine asset validation rules with ReceiptService attachment rules.
        $rules = array_merge([
            'name'              => ['required', 'string', 'max:255'],
            'category_id'       => ['required', 'exists:asset_categories,id'],
            'type_id'           => ['nullable', 'exists:asset_types,id'],
            'quantity'          => ['nullable', 'integer', 'min:1', 'max:100'],
            'serial_number'     => ['nullable', 'string', 'max:255'],
            'manufacturer'      => ['nullable', 'string', 'max:255'],
            'purchase_date'     => ['nullable', 'date'],
            'acquisition_cost'  => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'useful_life_years' => $requiresLifespan
                ? ['required', 'integer', 'min:1', 'max:50'] // Mandatory for capitalized PPE (>= ₱50,000).
                : ['nullable', 'integer', 'min:1', 'max:50'], // Optional for semi-expendable property (< ₱50,000).
            'warranty_expiry'   => ['nullable', 'date'],
            'location_id'       => ['required', 'exists:locations,id'],
            'condition'         => ['nullable', 'in:excellent,good,fair,poor'],
            'status'            => ['nullable', 'in:available,deployed,under_maintenance,out_of_service,lost,retired'],
            'notes'             => ['nullable', 'string'],
        ], ReceiptService::rules());

        // Merge custom receipt validation messages with the COA capitalization lifespan error message.
        $messages = array_merge(ReceiptService::messages(), [
            'useful_life_years.required' => 'Estimated lifespan (years) is required for assets costing ₱50,000.00 and above.',
        ]);

        // Run validation against the request.
        $validated = $request->validate($rules, $messages);

        // Default new assets to Good condition & Available status (ready for deployment)
        $validated['condition'] = ($validated['condition'] ?? 'good') === 'excellent' ? 'good' : ($validated['condition'] ?? 'good');
        $validated['status'] = $validated['status'] ?? 'available';

        // Enforce Condition <-> Status correspondence (Poor assets can never be Deployed or Available)
        $conditionStatusMap = [
            'excellent' => 'available',
            'good'      => 'available',
            'fair'      => 'under_maintenance',
            'poor'      => 'out_of_service',
        ];
        // Override status to 'out_of_service' if condition is 'poor' (unless already 'lost' or 'retired').
        if ($validated['condition'] === 'poor' && !in_array($validated['status'], ['lost', 'retired'], true)) {
            $validated['status'] = 'out_of_service';
        } elseif (!in_array($validated['status'], ['deployed', 'lost', 'retired'], true) && isset($conditionStatusMap[$validated['condition']])) {
            // Sync non-terminal, non-deployed statuses with the selected physical condition.
            $validated['status'] = $conditionStatusMap[$validated['condition']];
        }

        // Normalize batch registration quantity to at least 1 unit.
        $quantity = (int) ($validated['quantity'] ?? 1);
        if ($quantity < 1) $quantity = 1;

        // Automate Philippine Government Standard accounting parameters (COA Circular No. 2022-004 & GAM for LGUs)
        $category = AssetCategory::find($validated['category_id']);
        $type = !empty($validated['type_id']) ? AssetType::find($validated['type_id']) : null;
        $validated = PhilippineAccountingStandardService::applyCoaAccountingParameters(
            $validated,
            $category?->name,
            $type?->name
        );

        // Remove batch quantity and receipt upload inputs that are not columns on the assets table.
        unset($validated['quantity'], $validated['receipts'], $validated['receipt_reference_number']);

        // Preserve base serial number so multi-unit batches receive indexed suffixes (-1, -2, ...).
        $baseSerial = $validated['serial_number'] ?? null;

        // Create each asset unit, link receipt proofs, and write audit logs inside a single atomic transaction.
        $createdAssets = DB::transaction(function () use ($validated, $quantity, $category, $type, $baseSerial, $request) {
            // Reserve a contiguous batch of unique SKU codes via SkuGenerator.
            $skus = SkuGenerator::generateBatch(
                $quantity,
                $validated['category_id'] ?? null,
                $validated['type_id'] ?? null,
                $validated['name'] ?? null
            );
            $assets = [];

            foreach ($skus as $index => $sku) {
                // Prepare per-unit attributes with the generated SKU code.
                $recordData = $validated;
                $recordData['code'] = $sku;

                // Append a 1-based suffix to serial_number when registering multiple units from one submission.
                if (!empty($baseSerial)) {
                    $recordData['serial_number'] = $quantity > 1 ? "{$baseSerial}-" . ($index + 1) : $baseSerial;
                }

                // Insert the Asset database record.
                $asset = Asset::create($recordData);

                // Upload receipt files on the first asset, then share/link those receipt records to subsequent units in the batch.
                if ($index === 0) {
                    ReceiptService::attachFromRequest($asset, $request);
                    $asset->load('receipts');
                } elseif (!empty($assets[0]) && $assets[0]->receipts->isNotEmpty()) {
                    ReceiptService::linkExisting($assets[0]->receipts, $asset);
                }

                // Log asset creation in AuditTrailService for system history and tracking.
                AuditTrailService::log(
                    'created',
                    $asset,
                    "Asset [{$asset->name}] ({$asset->code}) registered into inventory.",
                    null,
                    $asset->only(['name', 'code', 'status', 'condition', 'category_id', 'location_id', 'acquisition_cost'])
                );

                // Append created asset to return list.
                $assets[] = $asset;
            }

            return $assets;
        });

        // Build flash notification message summarizing single or multi-unit registration.
        $count = count($createdAssets);
        $first = $createdAssets[0] ?? null;
        $skuList = collect($createdAssets)->pluck('code')->implode(', ');

        $message = $count > 1
            ? "Successfully registered {$count} assets: {$skuList}!"
            : "Asset [{$first?->name}] ({$first?->code}) registered successfully!";

        // Redirect back to the Assets tab with the success banner.
        return redirect()->route('assets.index', ['tab' => 'assets'])
            ->with('success', $message);
    }

    /**
     * Display the specified asset with complete 360-degree details.
     * Invoked by GET /assets/{asset} (`assets.show` in routes/web.php); renders resources/views/asset-management/assets/show.blade.php.
     */
    public function show(Asset $asset)
    {
        // Check whether the authenticated user is an administrator (admins see all audit logs on the asset).
        $isAdmin = auth()->user()?->isAdmin();

        // Eager-load all lifecycle, maintenance, inspection, deployment, document, supply, and audit relations.
        $asset->load([
            'category',
            'type',
            'location',
            'retiredBy',
            'maintenance.assignedUser',
            'inspections',
            'deployments.returnRecord',
            'deployments.approvedByUser',
            'returns.receivedByUser',
            'attachments',
            'accessories',
            'assetNeeds',
            'documents.uploader',
            'auditLogs' => function ($q) use ($isAdmin) {
                // Restrict non-admin users to viewing only their own audit log entries on this asset.
                if (!$isAdmin) {
                    $q->where('user_id', auth()->id());
                }
            },
            'auditLogs.user',
            'reportedAssets'
        ]);

        // Gather relevant OperationalRequirement records matched by the asset's type_id or linked AssetNeed requirement names.
        $operationalRequirements = collect();
        if ($asset->type_id) {
            $operationalRequirements = \App\Models\OperationalRequirement::where('asset_type_id', $asset->type_id)
                ->with(['assetType.assets.location'])
                ->get();
        }
        if ($asset->assetNeeds && $asset->assetNeeds->isNotEmpty()) {
            $needNames = $asset->assetNeeds->pluck('requirement')->toArray();
            $matchedReqs = \App\Models\OperationalRequirement::whereIn('requirement_type', $needNames)
                ->with(['assetType.assets.location'])
                ->get();
            $operationalRequirements = $operationalRequirements->concat($matchedReqs)->unique('id')->values();
        }

        // Precompute summary statistics displayed in the 360-degree asset profile header/tabs.
        $stats = [
            'total_maintenance_cost' => $asset->maintenance->sum('cost') ?? 0,
            'total_deployments'      => $asset->deployments->count(),
            'total_maintenances'     => $asset->maintenance->count(),
            'total_inspections'      => $asset->inspections->count(),
            'total_documents'        => $asset->documents->count(),
            'active_deployment'      => $asset->deployments->where('status', 'deployed')->sortByDesc('id')->first(),
        ];

        // Render the 360-degree asset detail Blade view.
        return view('asset-management.assets.show', [
            'asset' => $asset,
            'stats' => $stats,
            'operationalRequirements' => $operationalRequirements,
        ]);
    }

    /**
     * Show the form for editing the specified asset.
     * Invoked by GET /assets/{asset}/edit (`assets.edit`); redirects to the modal-driven Assets index.
     */
    public function edit(Asset $asset)
    {
        // Authorize via AssetPolicy::update().
        Gate::authorize('update', $asset);

        // Redirect to the Assets index tab where editing occurs via modal.
        return redirect()->route('assets.index', ['tab' => 'assets']);
    }

    /**
     * Update the specified asset in storage.
     * Invoked by PUT/PATCH /assets/{asset} (`assets.update` in routes/web.php).
     */
    public function update(Request $request, Asset $asset)
    {
        // Authorize via AssetPolicy::update().
        Gate::authorize('update', $asset);

        // Normalize inputs to get expected values (uppercase codes/serials, strip tags, parse currency strings).
        $input = $request->all();
        if (isset($input['code'])) {
            $input['code'] = strtoupper(trim(strip_tags($input['code'])));
        }
        if (isset($input['name'])) {
            $input['name'] = strip_tags(trim($input['name']));
        }
        if (isset($input['serial_number'])) {
            $input['serial_number'] = strtoupper(trim(strip_tags($input['serial_number'])));
        }
        if (isset($input['manufacturer'])) {
            $input['manufacturer'] = strip_tags(trim($input['manufacturer']));
        }
        if (isset($input['acquisition_cost']) && is_string($input['acquisition_cost'])) {
            $input['acquisition_cost'] = trim(str_replace([',', '₱', '$', 'PHP', ' '], '', $input['acquisition_cost']));
            if ($input['acquisition_cost'] === '') {
                $input['acquisition_cost'] = null;
            }
        }
        if (isset($input['notes'])) {
            $input['notes'] = strip_tags(trim($input['notes']));
        }
        if (isset($input['condition']) && strtolower((string) $input['condition']) === 'excellent') {
            $input['condition'] = 'good';
        }
        // Merge sanitized values onto the request prior to validation.
        $request->merge($input);

        // Validate updated asset fields, enforcing unique SKU code except for the current asset ID.
        $validated = $request->validate([
            'code'             => 'required|string|max:50|unique:assets,code,' . $asset->id,
            'name'             => 'required|string|max:255',
            'category_id'      => 'required|exists:asset_categories,id',
            'type_id'          => 'nullable|exists:asset_types,id',
            'serial_number'    => 'nullable|string|max:255',
            'manufacturer'     => 'nullable|string|max:255',
            'purchase_date'    => 'nullable|date',
            'acquisition_cost' => 'nullable|numeric|min:0|max:9999999999.99',
            'warranty_expiry'  => 'nullable|date',
            'location_id'      => 'required|exists:locations,id',
            'condition'        => 'required|in:good,fair,poor',
            'status'           => 'required|in:available,deployed,under_maintenance,out_of_service,lost,retired',
            'notes'            => 'nullable|string',
        ]);

        // Enforce Condition <-> Status correspondence (Poor assets can never be Deployed or Available)
        $conditionStatusMap = [
            'excellent' => 'available',
            'good'      => 'available',
            'fair'      => 'under_maintenance',
            'poor'      => 'out_of_service',
        ];
        if ($validated['condition'] === 'poor' && !in_array($validated['status'], ['lost', 'retired'], true)) {
            $validated['status'] = 'out_of_service';
        } elseif (!in_array($validated['status'], ['deployed', 'lost', 'retired'], true) && isset($conditionStatusMap[$validated['condition']])) {
            $validated['status'] = $conditionStatusMap[$validated['condition']];
        }

        // Enforce lifecycle transition rules via AssetLifecycleService whenever status changes.
        if ($validated['status'] !== $asset->status) {
            if (!AssetLifecycleService::canTransition($asset, $validated['status'])) {
                $statusLabels = AssetLifecycleService::statuses();
                $fromLabel = $statusLabels[$asset->status] ?? $asset->status;
                $toLabel   = $statusLabels[$validated['status']] ?? $validated['status'];
                throw ValidationException::withMessages([
                    'status' => "Invalid asset lifecycle transition: Cannot change status from [{$fromLabel}] to [{$toLabel}].",
                ]);
            }

            // Populate retirement metadata automatically if transitioning into the retired state for the first time.
            if ($validated['status'] === AssetLifecycleService::STATUS_RETIRED && !$asset->retirement_date) {
                $validated['retirement_date']   = now()->toDateString();
                $validated['retirement_reason'] = $validated['notes'] ?? 'Decommissioned via asset profile update.';
                $validated['retired_by']        = auth()->id();
            }
        }

        // Enforce accounting adjustments upon cost update (semi-expendable vs capitalized PPE threshold).
        if (isset($validated['acquisition_cost'])) {
            $newCost = (float) $validated['acquisition_cost'];
            if ($newCost < PhilippineAccountingStandardService::CAPITALIZATION_THRESHOLD) {
                // Below ₱50,000: classify as Semi-Expendable Property with zero residual/salvage value.
                $validated['salvage_value'] = 0.00;
                $validated['salvage_notes'] = 'Semi-Expendable Property (< ₱50,000.00 threshold). Non-depreciable; residual value set to ₱0.00.';
            } elseif (($asset->acquisition_cost === null || (float) $asset->acquisition_cost < PhilippineAccountingStandardService::CAPITALIZATION_THRESHOLD) && $newCost >= PhilippineAccountingStandardService::CAPITALIZATION_THRESHOLD) {
                // Newly capitalized asset: assign standard 20% residual value if not present
                if (empty($asset->salvage_value) || (float) $asset->salvage_value <= 0) {
                    $validated['salvage_value'] = round($newCost * PhilippineAccountingStandardService::DEFAULT_RESIDUAL_RATE, 2);
                    $validated['salvage_notes'] = 'Capitalized PPE (₱50,000.00+ threshold). Standard 20% residual value applied.';
                }
            }
        }

        // Snapshot previous values before updating so AuditTrailService records an accurate diff.
        $oldValues = $asset->only(['name', 'code', 'status', 'condition', 'category_id', 'type_id', 'location_id', 'acquisition_cost', 'serial_number', 'manufacturer']);

        // Persist the asset update and write the audit log atomically.
        DB::transaction(function () use ($asset, $validated, $oldValues) {
            $asset->update($validated);
            $newValues = $asset->only(['name', 'code', 'status', 'condition', 'category_id', 'type_id', 'location_id', 'acquisition_cost', 'serial_number', 'manufacturer']);

            AuditTrailService::log(
                'updated',
                $asset,
                "Asset [{$asset->code}] profile updated.",
                $oldValues,
                $newValues
            );
        });

        // Redirect back to the Assets index with confirmation.
        return redirect()->route('assets.index', ['tab' => 'assets'])
            ->with('success', "Asset [{$asset->code}] successfully updated!");
    }

    /**
     * Formal decommissioning and retirement of an asset.
     * Invoked by POST /assets/{asset}/retire (`assets.retire` in routes/web.php).
     */
    public function retire(Request $request, Asset $asset)
    {
        // Authorize via AssetPolicy::retire().
        Gate::authorize('retire', $asset);

        // Require a documented reason for formal decommissioning.
        $validated = $request->validate([
            'retirement_reason' => 'required|string|max:500',
        ]);

        // Execute retirement status transition, timestamping, and audit logging via AssetLifecycleService.
        AssetLifecycleService::retire($asset, $validated['retirement_reason'], auth()->user());

        // Redirect back to the previous view with a confirmation banner.
        return redirect()->back()->with('success', "Asset [{$asset->code}] has been formally decommissioned and retired.");
    }

    /**
     * Remove the specified asset from storage (safe delete or retire).
     * Invoked by DELETE /assets/{asset} (`assets.destroy` in routes/web.php).
     */
    public function destroy(Request $request, Asset $asset)
    {
        // Authorize via AssetPolicy::delete().
        Gate::authorize('delete', $asset);

        // Permanently delete only if the asset has no linked operational history; otherwise retire it to preserve audit integrity.
        $wasDeleted = AssetLifecycleService::safeDeleteOrRetire(
            $asset,
            $request->input('reason', 'Asset deleted via registry interface.'),
            auth()->user()
        );

        // Notify the user whether the asset was hard-deleted or safely retired instead.
        if ($wasDeleted) {
            return redirect()->route('assets.index', ['tab' => 'assets'])
                ->with('success', "Asset [{$asset->code}] was permanently removed from registry.");
        }

        return redirect()->route('assets.index', ['tab' => 'assets'])
            ->with('info', "Asset [{$asset->code}] has linked operational records (deployments/maintenance/inspections) and has been decommissioned and retired instead of deleted to protect audit trail integrity.");
    }

    /**
     * Search assets
     * Invoked by GET /assets/search (`assets.search` in routes/web.php); forwards the `q` query parameter to index.
     */
    public function search(Request $request)
    {
        // Redirect to the unified Assets index with the search filter prefilled.
        return redirect()->route('assets.index', [
            'tab'    => 'assets',
            'search' => $request->get('q'),
        ]);
    }

    /**
     * Export assets to CSV.
     * Invoked by GET /assets/export (`assets.export` in routes/web.php), honoring active search and dropdown filters.
     */
    public function export(Request $request): StreamedResponse
    {
        // Build the filtered export query with related category, type, location, and retiring user.
        $query = Asset::with(['category', 'type', 'location', 'retiredBy']);

        // Apply optional text search filter across code, name, serial number, and manufacturer.
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                  ->orWhere('name', 'like', "%{$search}%")
                  ->orWhere('serial_number', 'like', "%{$search}%")
                  ->orWhere('manufacturer', 'like', "%{$search}%");
            });
        }
        // Apply optional category filter.
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }
        // Apply optional type filter.
        if ($request->filled('type_id')) {
            $query->where('type_id', $request->type_id);
        }
        // Apply optional location filter.
        if ($request->filled('location_id')) {
            $query->where('location_id', $request->location_id);
        }
        // Apply optional condition filter.
        if ($request->filled('condition')) {
            $query->where('condition', $request->condition);
        }
        // Apply optional status filter.
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Generate a timestamped CSV download filename.
        $filename = 'assets_inventory_' . now()->format('Ymd_His') . '.csv';

        // Stream CSV output in 200-row chunks so large inventories export with minimal memory usage.
        $response = new StreamedResponse(function () use ($query) {
            // Open PHP output stream.
            $handle = fopen('php://output', 'w');

            // Add UTF-8 BOM for Excel compatibility
            fputs($handle, "\xEF\xBB\xBF");

            // CSV Header row
            fputcsv($handle, [
                'Asset Code',
                'Asset Name',
                'Category',
                'Asset Type',
                'Serial Number',
                'Manufacturer',
                'Location',
                'Condition',
                'Status',
                'Acquisition Cost (PHP)',
                'Purchase Date',
                'Warranty Expiry',
                'Retirement Date',
                'Retirement Reason',
                'Retired By',
                'Registered At',
            ]);

            // Stream matching assets in batches of 200 and format dates, currency, and human-readable status labels.
            $query->chunk(200, function ($assets) use ($handle) {
                foreach ($assets as $asset) {
                    fputcsv($handle, [
                        $asset->code,
                        $asset->name,
                        $asset->category?->name ?? 'N/A',
                        $asset->type?->name ?? 'N/A',
                        $asset->serial_number ?? 'N/A',
                        $asset->manufacturer ?? 'N/A',
                        $asset->location?->name ?? 'N/A',
                        ucfirst($asset->condition),
                        AssetLifecycleService::statuses()[$asset->status] ?? ucfirst(str_replace('_', ' ', $asset->status)),
                        $asset->acquisition_cost ? number_format($asset->acquisition_cost, 2) : '0.00',
                        $asset->purchase_date ? $asset->purchase_date->format('Y-m-d') : 'N/A',
                        $asset->warranty_expiry ? $asset->warranty_expiry->format('Y-m-d') : 'N/A',
                        $asset->retirement_date ? $asset->retirement_date->format('Y-m-d') : 'N/A',
                        $asset->retirement_reason ?? 'N/A',
                        $asset->retiredBy?->name ?? 'N/A',
                        $asset->created_at->format('Y-m-d H:i:s'),
                    ]);
                }
            });

            // Close output stream handle.
            fclose($handle);
        });

        // Configure UTF-8 CSV headers and attachment disposition.
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');

        // Return the streamed CSV download response.
        return $response;
    }
}
