<?php

// Declare the HTTP controllers namespace for resource routes in routes/web.php.
namespace App\Http\Controllers;

// Import AssetType model (app/Models/AssetType.php) representing equipment classifications and capability flags.
use App\Models\AssetType;
// Import Request to handle incoming HTTP inputs, validation, and user role checks.
use Illuminate\Http\Request;

/**
 * Manages CRUD operations for AssetType classifications (e.g., Fire Extinguisher, Generator, Vehicle).
 * Connected to `asset-types` resource routes in routes/web.php and delegates listing to AssetController::index (types tab).
 */
class AssetTypeController extends Controller
{
    /**
     * Display a listing of asset types within the unified Assets hub.
     * Invoked by GET /asset-types (`asset-types.index` in routes/web.php); delegates to AssetController::index with tab=types.
     */
    public function index(Request $request)
    {
        // Reuse the unified Assets hub controller while forcing the active tab to 'types'.
        return app(AssetController::class)->index($request->merge(['tab' => 'types']));
    }

    /**
     * Show the form for creating a new asset type.
     * Invoked by GET /asset-types/create (`asset-types.create`); redirects because creation happens in a modal on the Assets page.
     */
    public function create(Request $request)
    {
        // Block read-only viewer/staff roles from accessing the creation endpoint.
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        // Redirect to the Assets hub with the 'types' tab active.
        return redirect()->route('assets.index', ['tab' => 'types']);
    }

    /**
     * Store a newly created asset type in storage.
     * Invoked by POST /asset-types (`asset-types.store` in routes/web.php).
     */
    public function store(Request $request)
    {
        // Prevent viewer or barangay staff accounts from creating asset types.
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        // Sanitize the submitted type name by trimming whitespace and removing HTML tags.
        if ($request->has('name')) {
            $request->merge(['name' => strip_tags(trim($request->name))]);
        }

        // Validate the parent category and boolean feature flags used across maintenance, inspection, accessories, and requirements.
        $validated = $request->validate([
            'category_id'                       => 'nullable|exists:asset_categories,id', // Optional link to AssetCategory.
            'name'                              => 'required|string|max:255', // Display name of the asset type.
            'serialized'                        => 'boolean', // Whether assets of this type carry individual serial numbers.
            'borrowable'                        => 'boolean', // Whether assets of this type can be deployed/borrowed.
            'requires_maintenance'              => 'boolean', // Whether periodic maintenance schedules apply.
            'requires_inspection'               => 'boolean', // Whether periodic inspections apply.
            'has_accessories'                   => 'boolean', // Whether assets can bundle accessories.
            'has_attachments'                   => 'boolean', // Whether assets support detachable components/attachments.
            'requires_operational_requirements' => 'boolean', // Whether consumables/operational needs apply.
        ]);

        // Cast checkboxes boolean: ensure unchecked HTML checkboxes become explicit false booleans.
        $checkboxes = [
            'serialized', 'borrowable', 'requires_maintenance', 
            'requires_inspection', 'has_accessories', 'has_attachments', 
            'requires_operational_requirements'
        ];
        // Convert each checkbox input using Request::boolean() so missing inputs default to false.
        foreach ($checkboxes as $cb) {
            $validated[$cb] = $request->boolean($cb);
        }

        // Persist the new AssetType record in the database.
        $created = AssetType::create($validated);

        // If created inline from the "Add Asset" modal, redirect back to the Assets tab and reopen that modal with the new type pre-selected.
        if ($request->input('return_to') === 'assets') {
            return redirect()->route('assets.index', [
                'tab'              => 'assets',
                'reopen_add_asset' => 1,
                'selected_type_id' => $created->id,
            ])->with('success', 'Asset type successfully created!');
        }

        // Otherwise return to the Asset Types listing in the Assets hub.
        return redirect()->route('assets.index', ['tab' => 'types'])
            ->with('success', 'Asset type successfully created!');
    }

    /**
     * Show the form for editing the specified asset type.
     * Invoked by GET /asset-types/{asset_type}/edit (`asset-types.edit`); redirects to the modal-driven Assets hub.
     */
    public function edit(Request $request, AssetType $assetType)
    {
        // Reject viewer/staff users with 403 Forbidden.
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        // Redirect to the Assets hub (types tab) where editing occurs via modal.
        return redirect()->route('assets.index', ['tab' => 'types']);
    }

    /**
     * Update the specified asset type in storage.
     * Invoked by PUT/PATCH /asset-types/{asset_type} (`asset-types.update` in routes/web.php).
     */
    public function update(Request $request, AssetType $assetType)
    {
        // Block viewer/staff users from modifying asset type configurations.
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        // Sanitize the type name input before validation.
        if ($request->has('name')) {
            $request->merge(['name' => strip_tags(trim($request->name))]);
        }

        // Validate category linkage, type name, and capability boolean flags.
        $validated = $request->validate([
            'category_id'                       => 'nullable|exists:asset_categories,id',
            'name'                              => 'required|string|max:255',
            'serialized'                        => 'boolean',
            'borrowable'                        => 'boolean',
            'requires_maintenance'              => 'boolean',
            'requires_inspection'               => 'boolean',
            'has_accessories'                   => 'boolean',
            'has_attachments'                   => 'boolean',
            'requires_operational_requirements' => 'boolean',
        ]);

        // List all boolean capability checkbox fields so unchecked boxes are explicitly saved as false.
        $checkboxes = [
            'serialized', 'borrowable', 'requires_maintenance', 
            'requires_inspection', 'has_accessories', 'has_attachments', 
            'requires_operational_requirements'
        ];
        // Normalize every checkbox flag to a strict PHP boolean.
        foreach ($checkboxes as $cb) {
            $validated[$cb] = $request->boolean($cb);
        }

        // Apply the validated changes to the bound AssetType model.
        $assetType->update($validated);

        // Redirect back to the Asset Types tab with a confirmation banner.
        return redirect()->route('assets.index', ['tab' => 'types'])
            ->with('success', 'Asset type successfully updated!');
    }

    /**
     * Remove the specified asset type from storage.
     * Invoked by DELETE /asset-types/{asset_type} (`asset-types.destroy` in routes/web.php).
     */
    public function destroy(Request $request, AssetType $assetType)
    {
        // Block viewer/staff users from deleting asset types.
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        // Delete the AssetType record from the database.
        $assetType->delete();

        // Redirect back to the Asset Types tab with a deletion confirmation message.
        return redirect()->route('assets.index', ['tab' => 'types'])
            ->with('success', 'Asset type successfully deleted!');
    }
}
