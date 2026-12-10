<?php

// Declare the root HTTP controllers namespace for routes registered in routes/web.php.
namespace App\Http\Controllers;

// Import StoreAssetNeedRequest (app/Http/Requests/StoreAssetNeedRequest.php) for creation authorization and validation.
use App\Http\Requests\StoreAssetNeedRequest;
// Import UpdateAssetNeedRequest (app/Http/Requests/UpdateAssetNeedRequest.php) for update authorization and validation.
use App\Http\Requests\UpdateAssetNeedRequest;
// Import Asset model (app/Models/Asset.php) to resolve the linked asset and its AssetType name.
use App\Models\Asset;
// Import AssetNeed model (app/Models/AssetNeed.php) representing per-asset consumable/supply needs.
use App\Models\AssetNeed;
// Import AssetNeedStatusService (referenced alongside asset need status rules).
use App\Services\AssetNeedStatusService;
// Import Request for HTTP input, JSON/AJAX detection, and current user checks.
use Illuminate\Http\Request;

/**
 * Manages CRUD and stock replenishment for AssetNeed records (supplies tied to specific assets, such as fuel or batteries).
 * Connected to `asset-needs` resource routes and `asset-needs.replenish` in routes/web.php, and OperationalRequirementController::index.
 */
class AssetNeedController extends Controller
{
    /**
     * Display a listing of asset needs with optional filters.
     * Invoked by GET /asset-needs (`asset-needs.index`); delegates to OperationalRequirementController::index which renders the combined view.
     */
    public function index(Request $request)
    {
        // Delegate listing and filtering to OperationalRequirementController so asset needs share the unified Operational Requirements hub.
        return app(OperationalRequirementController::class)->index($request);
    }

    /**
     * Authorize that the current user can manage asset needs.
     * Denies viewer and barangay staff roles from mutating asset need records.
     */
    protected function authorizeEditor(Request $request): void
    {
        // Abort with 403 Forbidden if the authenticated user is a viewer or staff member.
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }
    }

    /**
     * Show the form for creating a new asset need (redirect to index for modal).
     * Invoked by GET /asset-needs/create (`asset-needs.create` in routes/web.php).
     */
    public function create(Request $request)
    {
        // Verify the user has write permissions before redirecting to the index page.
        $this->authorizeEditor($request);

        // Redirect to the unified index view where creation is handled via modal.
        return redirect()->route('asset-needs.index');
    }

    /**
     * Display the specified asset need.
     * Invoked by GET /asset-needs/{asset_need} (`asset-needs.show` in routes/web.php).
     */
    public function show(Request $request, AssetNeed $assetNeed)
    {
        // For AJAX/JSON fetches (e.g., populating view/edit modals), return the need with its parent asset as JSON.
        if ($request->wantsJson() || $request->ajax()) {
            return response()->json($assetNeed->load('asset'));
        }

        // For standard browser navigation, redirect to the index filtered to this need and open its detail context.
        return redirect()->route('asset-needs.index', [
            'search' => $assetNeed->requirement,
            'view_need_id' => $assetNeed->id,
        ]);
    }

    /**
     * Show the form for editing the specified asset need (redirect to index for modal).
     * Invoked by GET /asset-needs/{asset_need}/edit (`asset-needs.edit` in routes/web.php).
     */
    public function edit(Request $request, AssetNeed $assetNeed)
    {
        // Verify the user has write permissions.
        $this->authorizeEditor($request);

        // Redirect to the unified index page where editing occurs inside a modal.
        return redirect()->route('asset-needs.index');
    }

    /**
     * Store a newly created asset need.
     * Invoked by POST /asset-needs (`asset-needs.store` in routes/web.php), validated by StoreAssetNeedRequest.
     */
    public function store(StoreAssetNeedRequest $request)
    {
        // Double-check editor authorization at the controller boundary.
        $this->authorizeEditor($request);

        // Retrieve validated fields (including ReceiptService rules from StoreAssetNeedRequest).
        $validated = $request->validated();

        // Auto-sync asset_type from the linked asset's type name
        $asset = Asset::with('type')->findOrFail($validated['asset_id']);
        $validated['asset_type'] = $asset->type->name ?? 'Unknown';

        // Strip receipt upload inputs before inserting into the asset_needs table; receipts are stored polymorphically via ReceiptService.
        unset($validated['receipts'], $validated['receipt_reference_number']);
        // Create the AssetNeed record in the database.
        $need = AssetNeed::create($validated);
        // Attach any uploaded proof/receipt files and reference numbers to the newly created AssetNeed via ReceiptService.
        \App\Services\ReceiptService::attachFromRequest($need, $request);

        // Redirect to the Asset Needs index with a success flash banner.
        return redirect()->route('asset-needs.index')
            ->with('success', 'Asset need successfully created!');
    }

    /**
     * Update the specified asset need.
     * Invoked by PUT/PATCH /asset-needs/{asset_need} (`asset-needs.update`), validated by UpdateAssetNeedRequest.
     */
    public function update(UpdateAssetNeedRequest $request, AssetNeed $assetNeed)
    {
        // Ensure the user is authorized to modify asset needs.
        $this->authorizeEditor($request);

        // Extract validated input fields from UpdateAssetNeedRequest.
        $validated = $request->validated();

        // Auto-sync asset_type from the linked asset's type name
        $asset = Asset::with('type')->findOrFail($validated['asset_id']);
        $validated['asset_type'] = $asset->type->name ?? 'Unknown';

        // Persist the updated thresholds, levels, and asset linkage.
        $assetNeed->update($validated);

        // Redirect back to the index view with a confirmation message.
        return redirect()->route('asset-needs.index')
            ->with('success', 'Asset need successfully updated!');
    }

    /**
     * Remove the specified asset need.
     * Invoked by DELETE /asset-needs/{asset_need} (`asset-needs.destroy` in routes/web.php).
     */
    public function destroy(Request $request, AssetNeed $assetNeed)
    {
        // Ensure the user is authorized to delete asset needs.
        $this->authorizeEditor($request);

        // Delete the AssetNeed record from storage.
        $assetNeed->delete();

        // Redirect back to the index view with a deletion notice.
        return redirect()->route('asset-needs.index')
            ->with('success', 'Asset need successfully deleted!');
    }

    /**
     * Replenish stock for an asset need.
     * Invoked by POST /asset-needs/{asset_need}/replenish (`asset-needs.replenish` in routes/web.php).
     */
    public function replenish(Request $request, AssetNeed $assetNeed)
    {
        // Verify the user is authorized to replenish supplies.
        $this->authorizeEditor($request);

        // Eager-load the parent asset and its type to enforce equipment-specific refill restrictions.
        $assetNeed->load('asset.type');
        // Normalize asset and type names to lowercase for case-insensitive matching.
        $assetName = strtolower($assetNeed->asset->name ?? '');
        $typeName = strtolower($assetNeed->asset_type ?? $assetNeed->asset->type->name ?? '');
        // Enforce domain rule: barangay staff cannot refill fire extinguishers directly (must be serviced externally).
        if (str_contains($assetName, 'fire extinguisher') || str_contains($typeName, 'fire extinguisher')) {
            return redirect()->route('asset-needs.index')
                ->with('error', 'Fire extinguishers cannot be refilled by barangay staff.');
        }

        // Strip commas and spaces from formatted numeric input (e.g., "1,000.50") before validation.
        if ($request->has('amount') && is_string($request->amount)) {
            $request->merge(['amount' => trim(str_replace([',', ' '], '', $request->amount))]);
        }

        // Validate that the replenishment amount is a positive number.
        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
        ]);

        // Delegate stock increment, capping/status recalculation, and audit logging to AssetNeed::replenish().
        $assetNeed->replenish((float) $validated['amount']);

        // Redirect back to the Asset Needs index with details of the replenished requirement.
        return redirect()->route('asset-needs.index')
            ->with('success', "Replenished {$assetNeed->requirement} for {$assetNeed->asset_type}.");
    }
}
