<?php

// Declare the HTTP Controller namespace for asset-linked accessory CRUD and stock adjustments.
namespace App\Http\Controllers;

// Import FormRequest validating creation payloads and receipt uploads for asset accessories.
use App\Http\Requests\StoreAssetAccessoryRequest;
// Import FormRequest validating updates to existing asset accessories.
use App\Http\Requests\UpdateAssetAccessoryRequest;
// Import Asset model to resolve parent asset details (e.g., AssetType name).
use App\Models\Asset;
// Import AssetAccessory Eloquent model for accessory persistence and stock updates.
use App\Models\AssetAccessory;
// Import AssetAccessoryService (domain helper associated with asset accessory operations).
use App\Services\AssetAccessoryService;
// Import Request for index, show, destroy, and adjustQuantity endpoints.
use Illuminate\Http\Request;

/**
 * Controller managing AssetAccessory records linked to specific Assets.
 *
 * Registered in routes/web.php via Route::resource('asset-accessories', AssetAccessoryController::class)->except(['create', 'edit'])
 * plus POST asset-accessories/{asset_accessory}/adjust-quantity (asset-accessories.adjust-quantity).
 * UI listing is delegated to AttachmentController's unified Attachments & Accessories hub.
 */
class AssetAccessoryController extends Controller
{
    /**
     * Display a listing of the resource within the unified Attachments & Accessories hub.
     *
     * Delegates to AttachmentController::index() while defaulting the active tab to 'accessories'.
     */
    public function index(Request $request)
    {
        // Invoke AttachmentController::index() via the container with tab defaulted to 'accessories'.
        return app(AttachmentController::class)->index($request->merge(['tab' => $request->get('tab', 'accessories')]));
    }

    /**
     * Store a newly created resource in storage.
     *
     * Handles POST /asset-accessories (route: asset-accessories.store) using StoreAssetAccessoryRequest.
     */
    public function store(StoreAssetAccessoryRequest $request)
    {
        // Extra guard preventing viewer and staff roles from creating asset accessories.
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        // Retrieve validated fields from StoreAssetAccessoryRequest.
        $validated = $request->validated();
        
        // Load the parent Asset and its AssetType relation to denormalize asset_type onto the accessory.
        $asset = Asset::with('type')->findOrFail($validated['asset_id']);
        // Store the parent asset's type name, defaulting to 'Unknown' if no type is linked.
        $validated['asset_type'] = $asset->type->name ?? 'Unknown';

        // Persist the new AssetAccessory record in storage.
        $accessory = AssetAccessory::create($validated);
        // Save any uploaded proof-of-cost receipt files and link them to the new accessory via ReceiptService.
        \App\Services\ReceiptService::attachFromRequest($accessory, $request);

        // Redirect back to the asset-accessories index (unified hub) with a confirmation flash message.
        return redirect()->route('asset-accessories.index')
            ->with('success', 'Asset accessory successfully created with supporting documents!');
    }

    /**
     * Display the specified asset accessory.
     *
     * Returns JSON with asset and receipts relations for AJAX/API callers, or redirects to the hub modal.
     */
    public function show(Request $request, AssetAccessory $assetAccessory)
    {
        // Serve JSON data when requested by frontend AJAX/fetch calls (e.g., detail/edit modals).
        if ($request->wantsJson() || $request->ajax()) {
            return response()->json($assetAccessory->load(['asset', 'receipts']));
        }

        // Redirect standard browser requests to the attachments hub pre-selecting this accessory modal.
        return redirect()->route('attachments.index', [
            'tab' => 'accessories',
            'view_accessory_id' => $assetAccessory->id,
        ]);
    }

    /**
     * Update the specified resource in storage.
     *
     * Handles PUT/PATCH /asset-accessories/{asset_accessory} (route: asset-accessories.update).
     */
    public function update(UpdateAssetAccessoryRequest $request, AssetAccessory $assetAccessory)
    {
        // Deny viewer and staff roles from modifying existing asset accessories.
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        // Retrieve sanitized and validated input from UpdateAssetAccessoryRequest.
        $validated = $request->validated();

        // Reload the selected parent Asset and its type so asset_type stays synchronized if asset_id changed.
        $asset = Asset::with('type')->findOrFail($validated['asset_id']);
        // Update the denormalized asset_type string with the parent asset's type name or 'Unknown'.
        $validated['asset_type'] = $asset->type->name ?? 'Unknown';

        // Persist the validated updates onto the route-bound AssetAccessory model.
        $assetAccessory->update($validated);

        // Redirect back to the accessories index with a success message.
        return redirect()->route('asset-accessories.index')
            ->with('success', 'Asset accessory successfully updated!');
    }

    /**
     * Remove the specified resource from storage.
     *
     * Handles DELETE /asset-accessories/{asset_accessory} (route: asset-accessories.destroy).
     */
    public function destroy(Request $request, AssetAccessory $assetAccessory)
    {
        // Deny viewer and staff roles from deleting asset accessories.
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        // Delete the route-bound AssetAccessory record.
        $assetAccessory->delete();

        // Redirect back to the accessories index with deletion confirmation.
        return redirect()->route('asset-accessories.index')
            ->with('success', 'Asset accessory successfully deleted!');
    }

    /**
     * Adjust the quantity (restock/consume).
     *
     * Handles POST /asset-accessories/{asset_accessory}/adjust-quantity (route: asset-accessories.adjust-quantity).
     */
    public function adjustQuantity(Request $request, AssetAccessory $assetAccessory)
    {
        // Deny viewer and staff roles from adjusting accessory stock quantities.
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        // Validate adjustment action ('add' or 'subtract') and strictly positive integer amount.
        $validated = $request->validate([
            'action' => 'required|in:add,subtract',
            'amount' => 'required|integer|min:1',
        ]);

        // Increment quantity when restocking, or validate sufficient stock before subtracting.
        if ($validated['action'] === 'add') {
            $assetAccessory->quantity += $validated['amount'];
        } else {
            // Prevent negative stock by returning a validation error if amount exceeds current quantity.
            if ($assetAccessory->quantity < $validated['amount']) {
                return redirect()->back()->withErrors(['amount' => 'Cannot subtract more than current inventory quantity.']);
            }
            // Deduct consumed units from current quantity.
            $assetAccessory->quantity -= $validated['amount'];
        }

        // Persist the updated stock quantity to the database.
        $assetAccessory->save();

        // Choose past-tense verb matching the action for the user-facing success flash message.
        $verb = $validated['action'] === 'add' ? 'restocked' : 'consumed';
        // Redirect back to the accessories index with the stock adjustment confirmation.
        return redirect()->route('asset-accessories.index')
            ->with('success', "Accessory quantity {$verb} successfully!");
    }
}
