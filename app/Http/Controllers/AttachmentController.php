<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetAccessory;
use App\Models\AssetType;
use App\Models\Attachment;
use App\Services\AssetAccessoryService;
use Illuminate\Http\Request;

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
            $q->whereNull('condition')->orWhere('condition', '!=', 'poor');
        })->sum('quantity');
        $availableAttachments = Attachment::where('quantity', '>', 0)
            ->where(function ($q) {
                $q->whereNull('condition')->orWhere('condition', '!=', 'poor');
            })->count();

        $metrics = [
            'total_components'       => $totalAttachments,
            'total_attachments'      => $totalAttachments,
            'total_attachment_items' => $totalAttachmentItems,
            'available_components'   => $availableAttachments,
            'total_available_units'  => $totalAttachmentItems,
        ];

        // Reference Datasets
        $assets = Asset::with('type')->orderBy('code')->orderBy('name')->get();
        $assetTypes = AssetType::orderBy('name')->get();

        // Components Data Query
        $attachmentsQuery = Attachment::with(['asset', 'assetType']);
        if ($request->filled('search')) {
            $search = $request->search;
            $attachmentsQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('type', 'like', "%{$search}%")
                  ->orWhereHas('asset', function ($aq) use ($search) {
                      $aq->where('name', 'like', "%{$search}%")
                         ->orWhere('code', 'like', "%{$search}%");
                  });
            });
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
                                    $c->whereNull('condition')->orWhere('condition', '!=', 'poor');
                                });
                        });
                    } elseif (strtolower($st) === 'not available') {
                        $q->orWhere(function ($sub) {
                            $sub->where('quantity', '<=', 0)
                                ->orWhere('condition', 'poor');
                        });
                    }
                }
            });
        }

        // Sorting & Pagination handling
        $sortDir = strtolower($request->get('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';
        $sortBy = $request->get('sort_by');
        $allowedSorts = ['id', 'name', 'type', 'quantity', 'condition', 'created_at'];
        $sortColumn = in_array($sortBy, $allowedSorts, true) ? $sortBy : 'id';

        $attachments = $attachmentsQuery->orderBy($sortColumn, $sortDir)->paginate(10, ['*'], 'attachments_page')->withQueryString();
        $items = $attachments;

        return view('asset-management.components-parts.index', compact(
            'activeTab',
            'metrics',
            'items',
            'attachments',
            'assets',
            'assetTypes'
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
            'quantity'      => 'nullable|integer|min:0',
            'condition'     => 'nullable|string|in:excellent,good,fair,poor',
            'unit_cost'     => 'nullable|numeric|min:0',
        ], \App\Services\ReceiptService::rules());

        $validated = $request->validate($rules, \App\Services\ReceiptService::messages());

        if (empty($validated['quantity'])) {
            $validated['quantity'] = 1;
        }

        // All newly added components default to Good condition
        $validated['condition'] = 'good';

        // If asset is selected but asset_type_id isn't, attempt to infer from asset
        if (!empty($validated['asset_id']) && empty($validated['asset_type_id'])) {
            $asset = Asset::find($validated['asset_id']);
            if ($asset && $asset->type_id) {
                $validated['asset_type_id'] = $asset->type_id;
            }
        }

        $receiptData = [
            'receipts' => $validated['receipts'] ?? null,
            'receipt_reference_number' => $validated['receipt_reference_number'] ?? null,
        ];
        unset($validated['receipts'], $validated['receipt_reference_number']);

        $attachment = Attachment::create($validated);
        \App\Services\ReceiptService::attachFromRequest($attachment, $request);

        return redirect()->route('attachments.index', ['tab' => 'attachments'])
            ->with('success', 'Attachment successfully created with supporting documents!');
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
