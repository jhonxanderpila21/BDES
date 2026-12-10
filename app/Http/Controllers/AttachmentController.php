<?php

// Declare the root HTTP controllers namespace for routes defined in routes/web.php.
namespace App\Http\Controllers;

// Import Asset model (app/Models/Asset.php) to populate parent asset dropdowns and infer asset_type_id.
use App\Models\Asset;
// Import AssetAccessory model (available alongside component/accessory management).
use App\Models\AssetAccessory;
// Import AssetType model (app/Models/AssetType.php) to link components to equipment classifications.
use App\Models\AssetType;
// Import Attachment model (app/Models/Attachment.php) representing trackable asset components/attachments.
use App\Models\Attachment;
// Import AssetAccessoryService (domain service import retained for component/accessory context).
use App\Services\AssetAccessoryService;
// Import ReceiptService (app/Services/ReceiptService.php) to validate and link uploaded purchase receipts across batch-created components.
use App\Services\ReceiptService;
// Import SkuGenerator (app/Services/SkuGenerator.php) to generate unique CMP-prefixed component SKU codes.
use App\Services\SkuGenerator;
// Import Request to read query filters, form payloads, and user roles.
use Illuminate\Http\Request;
// Import DB facade to wrap multi-unit component creation and receipt linking inside a database transaction.
use Illuminate\Support\Facades\DB;

/**
 * Manages CRUD operations for Asset Components / Attachments (CMP-prefixed trackable sub-items).
 * Connected to `attachments` resource routes in routes/web.php, SkuGenerator, ReceiptService, and resources/views/asset-management/components-parts/index.blade.php.
 */
class AttachmentController extends Controller
{
    /**
     * Display a listing of asset components.
     * Invoked by GET /attachments (`attachments.index` in routes/web.php).
     */
    public function index(Request $request)
    {
        // Set the active tab identifier used by the shared components-parts Blade view.
        $activeTab = 'attachments';

        // Global High-Level Metrics (Components only)
        $totalAttachments = Attachment::count(); // Total component records in the registry.
        $totalAttachmentItems = (int) Attachment::where(function ($q) {
            $q->whereNull('condition')->orWhere('condition', '!=', 'poor');
        })->sum('quantity'); // Total unit quantity excluding poor-condition components.
        $availableAttachments = Attachment::where('quantity', '>', 0)
            ->where(function ($q) {
                $q->whereNull('condition')->orWhere('condition', '!=', 'poor');
            })->count(); // Count of component records with usable stock (> 0 and not poor).

        // Package summary KPI counters for the Blade view header cards.
        $metrics = [
            'total_components'       => $totalAttachments,
            'total_attachments'      => $totalAttachments,
            'total_attachment_items' => $totalAttachmentItems,
            'available_components'   => $availableAttachments,
            'total_available_units'  => $totalAttachmentItems,
        ];

        // Reference Datasets for dropdowns and modals in the view.
        $assets = Asset::with('type')->orderBy('code')->orderBy('name')->get();
        $assetTypes = AssetType::orderBy('name')->get();

        // Components Data Query with eager-loaded parent asset and asset type.
        $attachmentsQuery = Attachment::with(['asset', 'assetType']);
        // Search across component code, name, type label, or linked parent asset name/code.
        if ($request->filled('search')) {
            $search = $request->search;
            $attachmentsQuery->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                  ->orWhere('name', 'like', "%{$search}%")
                  ->orWhere('type', 'like', "%{$search}%")
                  ->orWhereHas('asset', function ($aq) use ($search) {
                      $aq->where('name', 'like', "%{$search}%")
                         ->orWhere('code', 'like', "%{$search}%");
                  });
            });
        }
        // Filter by component type text values via Controller::filterValues().
        if ($types = $this->filterValues($request, 'type')) {
            $attachmentsQuery->whereIn('type', $types);
        }
        // Filter by physical condition values (excellent, good, fair, poor).
        if ($conditions = $this->filterValues($request, 'condition')) {
            $attachmentsQuery->whereIn('condition', $conditions);
        }
        // Filter by linked parent Asset IDs.
        if ($assetIds = $this->filterValues($request, 'asset_id')) {
            $attachmentsQuery->whereIn('asset_id', $assetIds);
        }
        // Filter by linked AssetType IDs.
        if ($assetTypeIds = $this->filterValues($request, 'asset_type_id')) {
            $attachmentsQuery->whereIn('asset_type_id', $assetTypeIds);
        }
        // Filter by computed availability status ('available' vs 'not available').
        if ($statuses = $this->filterValues($request, 'status')) {
            $attachmentsQuery->where(function ($q) use ($statuses) {
                foreach ($statuses as $st) {
                    if (strtolower($st) === 'available') {
                        // Available requires positive quantity and non-poor condition.
                        $q->orWhere(function ($sub) {
                            $sub->where('quantity', '>', 0)
                                ->where(function ($c) {
                                    $c->whereNull('condition')->orWhere('condition', '!=', 'poor');
                                });
                        });
                    } elseif (strtolower($st) === 'not available') {
                        // Not available matches zero/negative quantity or poor condition.
                        $q->orWhere(function ($sub) {
                            $sub->where('quantity', '<=', 0)
                                ->orWhere('condition', 'poor');
                        });
                    }
                }
            });
        }

        // Sorting & Pagination handling with an allowlisted set of sortable columns.
        $sortDir = strtolower($request->get('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';
        $sortBy = $request->get('sort_by');
        $allowedSorts = ['id', 'code', 'name', 'type', 'quantity', 'condition', 'created_at'];
        $sortColumn = in_array($sortBy, $allowedSorts, true) ? $sortBy : 'id';

        // Paginate 10 rows per page using the 'attachments_page' query key and preserve filters.
        $attachments = $attachmentsQuery->orderBy($sortColumn, $sortDir)->paginate(10, ['*'], 'attachments_page')->withQueryString();
        // Alias $attachments as $items to match the shared components-parts Blade template variable.
        $items = $attachments;
        // Preview the next CMP component sequence number for the "Add Component" modal.
        $nextComponentNumber = SkuGenerator::nextComponentNumber('CMP');

        // Render resources/views/asset-management/components-parts/index.blade.php.
        return view('asset-management.components-parts.index', compact(
            'activeTab',
            'metrics',
            'items',
            'attachments',
            'assets',
            'assetTypes',
            'nextComponentNumber'
        ));
    }

    /**
     * Show the form for creating a new attachment.
     * Invoked by GET /attachments/create (`attachments.create`); redirects to the modal-driven index page.
     */
    public function create(Request $request)
    {
        // Prevent viewer and staff roles from accessing creation endpoints.
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        // Redirect to the attachments index tab.
        return redirect()->route('attachments.index', ['tab' => 'attachments']);
    }

    /**
     * Store a newly created attachment in storage.
     * Invoked by POST /attachments (`attachments.store` in routes/web.php).
     */
    public function store(Request $request)
    {
        // Reject viewer and staff users with 403 Forbidden.
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        // Sanitize text fields (name and type) by stripping HTML tags and trimming whitespace.
        $input = $request->all();
        if (isset($input['name'])) {
            $input['name'] = strip_tags(trim($input['name']));
        }
        if (isset($input['type'])) {
            $input['type'] = strip_tags(trim($input['type']));
        }
        $request->merge($input);

        // Merge component validation rules with ReceiptService attachment rules.
        $rules = array_merge([
            'name'          => 'required|string|max:255',
            'type'          => 'nullable|string|max:255',
            'asset_type_id' => 'nullable|exists:asset_types,id',
            'asset_id'      => 'nullable|exists:assets,id',
            'quantity'      => 'nullable|integer|min:1|max:100',
            'condition'     => 'nullable|string|in:excellent,good,fair,poor',
            'unit_cost'     => 'nullable|numeric|min:0',
        ], ReceiptService::rules());

        // Validate the request using custom receipt validation messages.
        $validated = $request->validate($rules, ReceiptService::messages());

        // Determine how many individual serialized component records to generate (minimum 1).
        $quantity = max(1, (int) ($validated['quantity'] ?? 1));

        // All newly added components default to Good condition
        $validated['condition'] = 'good';

        // If asset is selected but asset_type_id isn't, attempt to infer from asset
        if (!empty($validated['asset_id']) && empty($validated['asset_type_id'])) {
            $asset = Asset::find($validated['asset_id']);
            if ($asset && $asset->type_id) {
                $validated['asset_type_id'] = $asset->type_id;
            }
        }

        // Remove batch quantity and receipt upload fields before creating individual Attachment rows.
        unset($validated['quantity'], $validated['receipts'], $validated['receipt_reference_number']);

        // Atomically create one Attachment row per unit with unique CMP codes and shared receipt proofs.
        $createdComponents = DB::transaction(function () use ($validated, $quantity, $request) {
            // Generate $quantity sequential component SKU codes via SkuGenerator.
            $codes = SkuGenerator::generateComponentBatch($quantity);
            $components = [];

            // Create each individual component record with quantity = 1.
            foreach ($codes as $index => $code) {
                $recordData = $validated;
                $recordData['code'] = $code;
                $recordData['quantity'] = 1;

                // Insert the Attachment database record.
                $component = Attachment::create($recordData);

                // Upload and attach receipts on the first unit, then link those same receipt records to sibling units.
                if ($index === 0) {
                    ReceiptService::attachFromRequest($component, $request);
                    $component->load('receipts');
                } elseif (!empty($components[0]) && $components[0]->receipts->isNotEmpty()) {
                    ReceiptService::linkExisting($components[0]->receipts, $component);
                }

                // Collect the created component for summary messaging.
                $components[] = $component;
            }

            return $components;
        });

        // Build a summary flash message listing the created component SKU code(s).
        $count = count($createdComponents);
        $first = $createdComponents[0] ?? null;
        $codeList = collect($createdComponents)->pluck('code')->implode(', ');

        $message = $count > 1
            ? "Successfully created {$count} components: {$codeList}!"
            : "Component [{$first?->name}] ({$first?->code}) successfully created!";

        // Redirect back to the components index with the success notification.
        return redirect()->route('attachments.index', ['tab' => 'attachments'])
            ->with('success', $message);
    }

    /**
     * Display the specified attachment.
     * Invoked by GET /attachments/{attachment} (`attachments.show` in routes/web.php).
     */
    public function show(Request $request, Attachment $attachment)
    {
        // Return JSON with related asset, assetType, and receipts for AJAX/modal detail requests.
        if ($request->wantsJson() || $request->ajax()) {
            return response()->json($attachment->load(['asset', 'assetType', 'receipts']));
        }

        // For regular page requests, redirect to the index with the attachment ID highlighted for viewing.
        return redirect()->route('attachments.index', [
            'tab' => 'attachments',
            'view_attachment_id' => $attachment->id,
        ]);
    }

    /**
     * Show the form for editing the specified attachment.
     * Invoked by GET /attachments/{attachment}/edit (`attachments.edit`).
     */
    public function edit(Request $request, Attachment $attachment)
    {
        // Deny edit access to viewer and staff roles.
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        // Redirect to the attachments index where editing is handled via modal.
        return redirect()->route('attachments.index', ['tab' => 'attachments']);
    }

    /**
     * Update the specified attachment in storage.
     * Invoked by PUT/PATCH /attachments/{attachment} (`attachments.update` in routes/web.php).
     */
    public function update(Request $request, Attachment $attachment)
    {
        // Block viewer and staff users from updating components.
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        // Sanitize text fields before validation.
        $input = $request->all();
        if (isset($input['name'])) {
            $input['name'] = strip_tags(trim($input['name']));
        }
        if (isset($input['type'])) {
            $input['type'] = strip_tags(trim($input['type']));
        }
        $request->merge($input);

        // Validate updated component metadata, linkage, quantity, and condition.
        $validated = $request->validate([
            'name'          => 'required|string|max:255',
            'type'          => 'nullable|string|max:255',
            'asset_type_id' => 'nullable|exists:asset_types,id',
            'asset_id'      => 'nullable|exists:assets,id',
            'quantity'      => 'nullable|integer|min:0',
            'condition'     => 'nullable|string|in:excellent,good,fair,poor',
        ]);

        // Infer asset_type_id from the linked parent Asset if none was explicitly provided.
        if (!empty($validated['asset_id']) && empty($validated['asset_type_id'])) {
            $asset = Asset::find($validated['asset_id']);
            if ($asset && $asset->type_id) {
                $validated['asset_type_id'] = $asset->type_id;
            }
        }

        // Persist the updated component attributes.
        $attachment->update($validated);

        // Redirect back to the attachments index with a success message.
        return redirect()->route('attachments.index', ['tab' => 'attachments'])
            ->with('success', 'Attachment successfully updated!');
    }

    /**
     * Remove the specified attachment from storage.
     * Invoked by DELETE /attachments/{attachment} (`attachments.destroy` in routes/web.php).
     */
    public function destroy(Request $request, Attachment $attachment)
    {
        // Block viewer and staff users from deleting components.
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        // Delete the Attachment record from the database.
        $attachment->delete();

        // Redirect back to the attachments index with a confirmation banner.
        return redirect()->route('attachments.index', ['tab' => 'attachments'])
            ->with('success', 'Attachment successfully deleted!');
    }
}
