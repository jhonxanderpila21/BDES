<?php

// Controller namespace for HTTP request handlers.
namespace App\Http\Controllers;

// Asset model updated when returned equipment changes status/condition.
use App\Models\Asset;
// AssetReturn model storing return check-in records.
use App\Models\AssetReturn;
// Deployment model linked to active deployments being checked back in.
use App\Models\Deployment;
// Incoming HTTP request object.
use Illuminate\Http\Request;
// Database facade for atomic return + asset status updates.
use Illuminate\Support\Facades\DB;
// Validation rule builder (used to ensure only deployed assets are returned).
use Illuminate\Validation\Rule;

/**
 * Manages equipment return records and syncs Deployment and Asset statuses on check-in.
 * Connected to resource routes `returns.*` in routes/web.php and redirects views to `deployment.index`.
 */
class ReturnController extends Controller
{
    /**
     * Authorize that the current user can manage returns.
     * Blocks read-only viewers and staff accounts from mutating return records.
     */
    protected function authorizeEditor(Request $request): void
    {
        // Abort with HTTP 403 if the authenticated user has viewer or staff-level restrictions.
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }
    }

    /**
     * Redirect return listings to the unified DeploymentController index filtered to returned records.
     */
    public function index(Request $request)
    {
        // Forward existing query parameters while forcing status=returned on deployment.index.
        return redirect()->route('deployment.index', array_merge(['status' => 'returned'], $request->all()));
    }

    /**
     * Redirect the create route to the Deployment & Returns UI after checking edit permissions.
     */
    public function create(Request $request)
    {
        // Enforce operational write permissions before redirecting to the check-in UI.
        $this->authorizeEditor($request);

        // Return check-ins are initiated from the deployment index modal.
        return redirect()->route('deployment.index', ['status' => 'returned']);
    }

    /**
     * Return JSON details for AJAX callers or redirect browsers to the filtered deployment list.
     */
    public function show(Request $request, AssetReturn $return)
    {
        // Serve eager-loaded asset and deployment JSON when requested by modal/AJAX scripts.
        if ($request->wantsJson() || $request->ajax()) {
            return response()->json($return->load('asset', 'deployment'));
        }

        // Redirect standard browser requests to deployment.index pre-filtered by asset code or returner.
        return redirect()->route('deployment.index', [
            'status' => 'returned',
            'search' => $return->asset->code ?? $return->returned_by,
        ]);
    }

    /**
     * Redirect the edit route to the Deployment & Returns UI after checking edit permissions.
     */
    public function edit(Request $request, AssetReturn $return)
    {
        // Enforce operational write permissions before allowing access to edit workflows.
        $this->authorizeEditor($request);

        // Editing is handled within the deployment index page.
        return redirect()->route('deployment.index', ['status' => 'returned']);
    }

    /**
     * Record a newly returned asset, close its active deployment, and update the Asset status/condition.
     * Connected to POST /returns (`returns.store`).
     */
    public function store(Request $request)
    {
        // Ensure only authorized non-viewer/non-staff users can log asset returns.
        $this->authorizeEditor($request);

        // Locate the most recent active or pending_return deployment for this asset to link and validate dates.
        $activeDeployment = Deployment::where('asset_id', $request->asset_id)
            ->whereIn('status', ['active', 'pending_return'])
            ->latest('id')
            ->first();

        // Format the deployment date (YYYY-MM-DD) for the return_date >= deployment_date validation check.
        $depDate = $activeDeployment && $activeDeployment->deployment_date
            ? \Carbon\Carbon::parse($activeDeployment->deployment_date)->toDateString()
            : null;

        // Define validation rules ensuring the asset exists, is currently deployed, and return_date is valid.
        $rules = [
            'asset_id' => [
                'required',
                Rule::exists('assets', 'id')->where('status', 'deployed'),
            ],
            'returned_by'         => 'nullable|string|max:255',
            'return_date'         => array_merge(['required', 'date'], $depDate ? ['after_or_equal:' . $depDate] : []),
            'condition'           => 'required|in:excellent,good,fair,poor',
            'damage_notes'        => 'nullable|string',
            'missing_accessories' => 'nullable|string',
            'actual_location'     => 'nullable|string|max:255',
            'status'              => 'required|in:received,damage_noted,incomplete_accessories',
        ];

        // Custom error message showing the deployment date when return_date is earlier than deployment.
        $messages = [
            'return_date.after_or_equal' => "The return date cannot precede the deployment date ({$depDate}).",
        ];

        // Validate incoming request input against rules and custom messages.
        $validated = $request->validate($rules, $messages);

        // Atomically close the deployment, create the AssetReturn record, and update the Asset status/condition.
        DB::transaction(function () use ($validated, $activeDeployment) {
            // Link the return to the active deployment and mark that deployment as returned.
            if ($activeDeployment) {
                $validated['deployment_id'] = $activeDeployment->id;
                $activeDeployment->update(['status' => 'returned']);
            }

            // Persist the new AssetReturn record.
            AssetReturn::create($validated);

            // Sync the Asset status and condition based on the inspection condition upon return.
            $asset = Asset::find($validated['asset_id']);
            if ($asset) {
                $asset->status = match ($validated['condition']) {
                    'fair' => 'under_maintenance',
                    'poor' => 'out_of_service',
                    default => 'available',
                };
                $asset->condition = $validated['condition'];
                $asset->save();
            }
        });

        // Redirect back to the deployments hub with a confirmation flash message.
        return redirect()->route('deployment.index')
            ->with('success', 'Return successfully recorded and asset status updated!');
    }

    /**
     * Update an existing return record and re-sync the affected Asset(s).
     * Connected to PUT/PATCH /returns/{return} (`returns.update`).
     */
    public function update(Request $request, AssetReturn $return)
    {
        // Enforce write permissions before modifying a return record.
        $this->authorizeEditor($request);
        // Validate updated return attributes.
        $validated = $request->validate([
            'asset_id' => 'required|exists:assets,id',
            'returned_by' => 'nullable|string|max:255',
            'return_date' => 'required|date',
            'condition' => 'required|in:excellent,good,fair,poor',
            'damage_notes' => 'nullable|string',
            'missing_accessories' => 'nullable|string',
            'actual_location' => 'nullable|string|max:255',
            'status' => 'required|in:received,damage_noted,incomplete_accessories',
        ]);

        // Update the return record and synchronize asset status/condition atomically.
        DB::transaction(function () use ($validated, $return) {
            // Capture the previous asset ID to detect reassignment.
            $oldAssetId = $return->asset_id;

            // Save the validated updates onto the AssetReturn record.
            $return->update($validated);

            // If the return was reassigned to a different asset,
            // put the old asset back to 'deployed'.
            if ($oldAssetId !== (int) $validated['asset_id']) {
                if ($oldAsset = Asset::find($oldAssetId)) {
                    $oldAsset->status = 'deployed';
                    $oldAsset->save();
                }
            }

            // Update the target Asset's operational status and condition from the updated return record.
            $asset = Asset::find($validated['asset_id']);
            if ($asset) {
                $asset->status = match ($validated['condition']) {
                    'fair' => 'under_maintenance',
                    'poor' => 'out_of_service',
                    default => 'available',
                };
                $asset->condition = $validated['condition'];
                $asset->save();
            }
        });

        // Redirect via returns.index (which forwards to deployment.index?status=returned).
        return redirect()->route('returns.index')
            ->with('success', 'Return record successfully updated!');
    }

    /**
     * Delete a return record and optionally revert the asset status back to deployed.
     * Connected to DELETE /returns/{return} (`returns.destroy`).
     */
    public function destroy(AssetReturn $return)
    {
        // Enforce write permissions using the current global request helper.
        $this->authorizeEditor(request());
        // Delete the return record and revert the asset status inside a database transaction.
        DB::transaction(function () use ($return) {
            // Resolve the related Asset model before deleting the return record.
            $asset = $return->asset;
            $return->delete();

            // Optional: reverting is a business-logic decision, not a syntax fix â€”
            // remove this block if a deleted return record should NOT re-deploy the asset.
            // Restore the asset's status to 'deployed' if the return record is removed.
            if ($asset) {
                $asset->status = 'deployed';
                $asset->save();
            }
        });

        // Redirect back to the returns listing route with confirmation.
        return redirect()->route('returns.index')
            ->with('success', 'Return record successfully deleted!');
    }
}