<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetAccessory;
use App\Models\AssetCategory;
use App\Models\AssetType;
use App\Models\Attachment;
use App\Services\AssetAccessoryService;
use App\Services\ReceiptService;
use App\Services\SkuGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AttachmentController extends Controller
{
    /**
     * Display a listing of asset components.
     */
    public function index(Request $request)
    {
        $activeTab = 'attachments';

        // Global High-Level Metrics (Components only)
        $totalAttachments = Attachment::count();
        $totalAttachmentItems = (int) Attachment::where(function ($q) {
            $q->whereNull('condition')->orWhereNotIn('condition', ['fair', 'poor']);
        })->sum('quantity');
        $availableAttachments = Attachment::where('quantity', '>', 0)
            ->where(function ($q) {
                $q->whereNull('condition')->orWhereNotIn('condition', ['fair', 'poor']);
            })->count();

        $metrics = [
            'total_components'       => $totalAttachments,
            'total_attachments'      => $totalAttachments,
            'total_attachment_items' => $totalAttachmentItems,
            'available_components'   => $availableAttachments,
            'total_available_units'  => $totalAttachmentItems,
        ];

        // Reference Datasets
        $assets = Asset::with(['type', 'category'])->orderBy('code')->orderBy('name')->get();
        $assetTypes = AssetType::orderBy('name')->get();
        $categories = AssetCategory::orderBy('name')->get();

        // Components Data Query
        $attachmentsQuery = Attachment::with(['asset.category', 'assetType']);
        if ($request->filled('search')) {
            $search = $request->search;
            $attachmentsQuery->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                  ->orWhere('name', 'like', "%{$search}%")
                  ->orWhere('type', 'like', "%{$search}%")
                  ->orWhereHas('asset', function ($aq) use ($search) {
                      $aq->where('name', 'like', "%{$search}%")
                         ->orWhere('code', 'like', "%{$search}%")
                         ->orWhereHas('category', fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
                  });
            });
        }
        if ($categoryIds = $this->filterValues($request, 'category_id')) {
            $attachmentsQuery->whereHas('asset', fn ($aq) => $aq->whereIn('category_id', $categoryIds));
        }
        if ($types = $this->filterValues($request, 'type')) {
            $attachmentsQuery->whereIn('type', $types);
        }
        if ($conditions = $this->filterValues($request, 'condition')) {
            $attachmentsQuery->whereIn('condition', $conditions);
        }
        if ($assetIds = $this->filterValues($request, 'asset_id')) {
            $attachmentsQuery->whereIn('asset_id', $assetIds);
        }
        if ($assetTypeIds = $this->filterValues($request, 'asset_type_id')) {
            $attachmentsQuery->whereIn('asset_type_id', $assetTypeIds);
        }
        if ($statuses = $this->filterValues($request, 'status')) {
            $attachmentsQuery->where(function ($q) use ($statuses) {
                foreach ($statuses as $st) {
                    if (strtolower($st) === 'available') {
                        $q->orWhere(function ($sub) {
                            $sub->where('quantity', '>', 0)
                                ->where(function ($c) {
                                    $c->whereNull('condition')->orWhereNotIn('condition', ['fair', 'poor']);
                                });
                        });
                    } elseif (strtolower($st) === 'not available') {
                        $q->orWhere(function ($sub) {
                            $sub->where('quantity', '<=', 0)
                                ->orWhereIn('condition', ['fair', 'poor']);
                        });
                    }
                }
            });
        }

        // Sorting & Pagination handling
        $sortDir = strtolower($request->get('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';
        $sortBy = $request->get('sort_by');
        $allowedSorts = ['id', 'code', 'name', 'type', 'quantity', 'condition', 'created_at'];
        $sortColumn = in_array($sortBy, $allowedSorts, true) ? $sortBy : 'id';

        $attachments = $attachmentsQuery->orderBy($sortColumn, $sortDir)->paginate(10, ['*'], 'attachments_page')->withQueryString();
        $items = $attachments;
        $existingComponentMax = Attachment::withTrashed()
            ->whereNotNull('code')
            ->get(['code'])
            ->reduce(function ($carry, $row) {
                if (preg_match('/^([A-Z0-9]+)-(\d+)$/', (string) $row->code, $m)) {
                    $prefix = $m[1];
                    $num = (int) $m[2];
                    $carry[$prefix] = max($carry[$prefix] ?? 0, $num);
                }
                return $carry;
            }, []);

        return view('asset-management.components-parts.index', compact(
            'activeTab',
            'metrics',
            'items',
            'attachments',
            'assets',
            'assetTypes',
            'categories',
            'existingComponentMax'
        ));
    }

    /**
     * Show the form for creating a new attachment.
     */
    public function create(Request $request)
    {
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        return redirect()->route('attachments.index', ['tab' => 'attachments']);
    }

    /**
     * Store a newly created attachment in storage.
     */
    public function store(Request $request)
    {
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        $input = $request->all();
        if (isset($input['name'])) {
            $input['name'] = strip_tags(trim($input['name']));
        }
        if (isset($input['type'])) {
            $input['type'] = strip_tags(trim($input['type']));
        }
        $request->merge($input);

        $rules = array_merge([
            'name'          => 'required|string|max:255',
            'type'          => 'nullable|string|max:255',
            'asset_type_id' => 'nullable|exists:asset_types,id',
            'asset_id'      => 'nullable|exists:assets,id',
            'quantity'      => 'nullable|integer|min:1|max:100',
            'condition'     => 'nullable|string|in:excellent,good,fair,poor',
            'unit_cost'     => 'nullable|numeric|min:0',
        ], ReceiptService::rules());

        $validated = $request->validate($rules, ReceiptService::messages());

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

        unset($validated['quantity'], $validated['receipts'], $validated['receipt_reference_number']);

        $createdComponents = DB::transaction(function () use ($validated, $quantity, $request) {
            $codes = SkuGenerator::generateComponentBatch(
                $quantity,
                'CMP',
                $validated['name'] ?? null,
                !empty($validated['asset_id']) ? (int) $validated['asset_id'] : null
            );
            $components = [];

            foreach ($codes as $index => $code) {
                $recordData = $validated;
                $recordData['code'] = $code;
                $recordData['quantity'] = 1;

                $component = Attachment::create($recordData);

                if ($index === 0) {
                    ReceiptService::attachFromRequest($component, $request);
                    $component->load('receipts');
                } elseif (!empty($components[0]) && $components[0]->receipts->isNotEmpty()) {
                    ReceiptService::linkExisting($components[0]->receipts, $component);
                }

                $components[] = $component;
            }

            return $components;
        });

        $count = count($createdComponents);
        $first = $createdComponents[0] ?? null;
        $codeList = collect($createdComponents)->pluck('code')->implode(', ');

        $message = $count > 1
            ? "Successfully created {$count} components: {$codeList}!"
            : "Component [{$first?->name}] ({$first?->code}) successfully created!";

        return redirect()->route('attachments.index', ['tab' => 'attachments'])
            ->with('success', $message);
    }

    /**
     * Display the specified attachment.
     */
    public function show(Request $request, Attachment $attachment)
    {
        if ($request->wantsJson() || $request->ajax()) {
            return response()->json($attachment->load(['asset', 'assetType', 'receipts']));
        }

        return redirect()->route('attachments.index', [
            'tab' => 'attachments',
            'view_attachment_id' => $attachment->id,
        ]);
    }

    /**
     * Show the form for editing the specified attachment.
     */
    public function edit(Request $request, Attachment $attachment)
    {
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        return redirect()->route('attachments.index', ['tab' => 'attachments']);
    }

    /**
     * Update the specified attachment in storage.
     */
    public function update(Request $request, Attachment $attachment)
    {
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        $input = $request->all();
        if (isset($input['name'])) {
            $input['name'] = strip_tags(trim($input['name']));
        }
        if (isset($input['type'])) {
            $input['type'] = strip_tags(trim($input['type']));
        }
        $request->merge($input);

        $validated = $request->validate([
            'name'          => 'required|string|max:255',
            'type'          => 'nullable|string|max:255',
            'asset_type_id' => 'nullable|exists:asset_types,id',
            'asset_id'      => 'nullable|exists:assets,id',
            'quantity'      => 'nullable|integer|min:0',
            'condition'     => 'nullable|string|in:excellent,good,fair,poor',
        ]);

        if (!empty($validated['asset_id']) && empty($validated['asset_type_id'])) {
            $asset = Asset::find($validated['asset_id']);
            if ($asset && $asset->type_id) {
                $validated['asset_type_id'] = $asset->type_id;
            }
        }

        $attachment->update($validated);

        return redirect()->route('attachments.index', ['tab' => 'attachments'])
            ->with('success', 'Attachment successfully updated!');
    }

    /**
     * Remove the specified attachment from storage.
     */
    public function destroy(Request $request, Attachment $attachment)
    {
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        $attachment->delete();

        return redirect()->route('attachments.index', ['tab' => 'attachments'])
            ->with('success', 'Attachment successfully deleted!');
    }
}
