<?php

// Declare the HTTP Controller namespace for AssetCategory CRUD operations.
namespace App\Http\Controllers;

// Import the AssetCategory Eloquent model representing asset classification categories.
use App\Models\AssetCategory;
// Import Request to read user inputs, query flags, and authenticated user permissions.
use Illuminate\Http\Request;

/**
 * Controller managing CRUD endpoints for AssetCategory records.
 *
 * Registered via Route::resource('asset-categories', AssetCategoryController::class) in routes/web.php.
 * Delegates listing/UI views to AssetController's unified Assets hub (`tab=categories`).
 */
class AssetCategoryController extends Controller
{
    /**
     * Display a listing of asset categories within the unified Assets hub.
     *
     * Delegates to AssetController::index() with `tab` set to 'categories'.
     */
    public function index(Request $request)
    {
        // Forward the request to AssetController::index() so categories render in the unified Assets hub.
        return app(AssetController::class)->index($request->merge(['tab' => 'categories']));
    }

    /**
     * Show the form for creating a new asset category.
     *
     * Redirects authorized users to the categories tab of the unified Assets hub.
     */
    public function create(Request $request)
    {
        // Deny viewer and staff roles from accessing category creation.
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        // Redirect to assets.index with the categories tab active (modal-driven UI).
        return redirect()->route('assets.index', ['tab' => 'categories']);
    }

    /**
     * Store a newly created asset category in storage.
     *
     * Sanitizes name/description, validates uniqueness, creates AssetCategory, and handles inline return_to flows.
     */
    public function store(Request $request)
    {
        // Prevent viewer and staff roles from creating asset categories.
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        // Copy raw request inputs so HTML tags and extra whitespace can be stripped prior to validation.
        $input = $request->all();
        // Sanitize category name if provided.
        if (isset($input['name'])) {
            $input['name'] = strip_tags(trim($input['name']));
        }
        // Sanitize optional category description if provided.
        if (isset($input['description'])) {
            $input['description'] = strip_tags(trim($input['description']));
        }
        // Merge sanitized values back onto the Request object before validating.
        $request->merge($input);

        // Validate unique category name, optional description, and allowed status values.
        $validated = $request->validate([
            'name'        => 'required|string|max:255|unique:asset_categories,name',
            'description' => 'nullable|string',
            'status'      => 'in:active,inactive',
        ]);

        // Persist the new AssetCategory record and capture it for optional inline-creation redirect.
        $created = AssetCategory::create($validated);

        // If created inline from the Add Asset modal, redirect back to assets tab and reopen/pre-select it.
        if ($request->input('return_to') === 'assets') {
            return redirect()->route('assets.index', [
                'tab'                  => 'assets',
                'reopen_add_asset'     => 1,
                'selected_category_id' => $created->id,
            ])->with('success', 'Category successfully created!');
        }

        // Otherwise redirect back to the Categories tab in the unified Assets hub.
        return redirect()->route('assets.index', ['tab' => 'categories'])
            ->with('success', 'Category successfully created!');
    }

    /**
     * Show the form for editing the specified asset category.
     *
     * Redirects authorized users to the categories tab of the unified Assets hub.
     */
    public function edit(Request $request, AssetCategory $assetCategory)
    {
        // Deny viewer and staff roles from accessing category editing.
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        // Redirect to assets.index with the categories tab active (modal-driven UI).
        return redirect()->route('assets.index', ['tab' => 'categories']);
    }

    /**
     * Update the specified asset category in storage.
     *
     * Sanitizes name/description, validates uniqueness ignoring current record, and updates AssetCategory.
     */
    public function update(Request $request, AssetCategory $assetCategory)
    {
        // Prevent viewer and staff roles from modifying asset categories.
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        // Copy request payload to sanitize string fields before validation.
        $input = $request->all();
        // Sanitize updated category name if present.
        if (isset($input['name'])) {
            $input['name'] = strip_tags(trim($input['name']));
        }
        // Sanitize updated category description if present.
        if (isset($input['description'])) {
            $input['description'] = strip_tags(trim($input['description']));
        }
        // Apply sanitized values back onto the request.
        $request->merge($input);

        // Validate updated attributes while excluding the current category ID from the unique check.
        $validated = $request->validate([
            'name'        => 'required|string|max:255|unique:asset_categories,name,' . $assetCategory->id,
            'description' => 'nullable|string',
            'status'      => 'in:active,inactive',
        ]);

        // Persist validated changes to the route-bound AssetCategory model.
        $assetCategory->update($validated);

        // Redirect back to the Categories tab with a confirmation flash message.
        return redirect()->route('assets.index', ['tab' => 'categories'])
            ->with('success', 'Category successfully updated!');
    }

    /**
     * Remove the specified asset category from storage.
     *
     * Soft-deletes/removes the route-bound AssetCategory and redirects to the Categories tab.
     */
    public function destroy(Request $request, AssetCategory $assetCategory)
    {
        // Prevent viewer and staff roles from deleting asset categories.
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        // Delete the route-bound AssetCategory record (soft-deleted via Archivable/SoftDeletes on model).
        $assetCategory->delete();

        // Redirect back to the Categories tab with deletion confirmation.
        return redirect()->route('assets.index', ['tab' => 'categories'])
            ->with('success', 'Category successfully deleted!');
    }
}
