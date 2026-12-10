<?php

// Declare the HTTP Controller namespace for accessory inventory management.
namespace App\Http\Controllers;

// Import the Accessory Eloquent model representing catalog/stock accessory items.
use App\Models\Accessory;
// Import AssetType model (available for accessory-type classification context).
use App\Models\AssetType;
// Import Laravel's Request object for reading inputs, auth user, and query state.
use Illuminate\Http\Request;

/**
 * Controller managing CRUD endpoints for general Accessory inventory items.
 *
 * Registered via Route::resource('accessories', AccessoryController::class) in routes/web.php
 * and delegates UI listing/forms to the unified Attachments & Accessories hub (AttachmentController).
 */
class AccessoryController extends Controller
{
    /**
     * Display a listing of accessories within the unified Attachments & Accessories hub.
     *
     * Forwards the request to AttachmentController::index() with tab defaulting to 'accessories'.
     */
    public function index(Request $request)
    {
        // Resolve AttachmentController via the service container and force/default the active tab to 'accessories'.
        return app(AttachmentController::class)->index($request->merge(['tab' => $request->get('tab', 'accessories')]));
    }

    /**
     * Show the form for creating a new accessory.
     *
     * Redirects authorized users to the unified Attachments & Accessories modal-driven hub.
     */
    public function create(Request $request)
    {
        // Block viewer and staff roles from accessing the accessory creation flow.
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        // Redirect to the unified Attachments & Accessories hub on the accessories tab.
        return redirect()->route('attachments.index', ['tab' => 'accessories']);
    }

    /**
     * Store a newly created accessory in storage.
     *
     * Sanitizes name/currency inputs, validates stock fields, creates Accessory, and redirects.
     */
    public function store(Request $request)
    {
        // Enforce role-based access check: deny viewers and staff from creating accessories.
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        // Copy raw request payload so text and currency fields can be normalized before validation.
        $input = $request->all();
        // Strip HTML tags and surrounding whitespace from the accessory name if provided.
        if (isset($input['name'])) {
            $input['name'] = strip_tags(trim($input['name']));
        }
        // Normalize string unit_cost by removing formatting commas, currency symbols/codes, and spaces.
        if (isset($input['unit_cost']) && is_string($input['unit_cost'])) {
            $input['unit_cost'] = trim(str_replace([',', 'â‚±', '$', 'PHP', ' '], '', $input['unit_cost']));
            // Convert empty cleaned string to null so the nullable numeric rule accepts blank unit costs.
            if ($input['unit_cost'] === '') {
                $input['unit_cost'] = null;
            }
        }
        // Merge sanitized values back onto the current Request instance.
        $request->merge($input);

        // Validate sanitized input against Accessory schema and asset_types foreign key.
        $validated = $request->validate([
            'name'              => 'required|string|max:255',
            'asset_type_id'     => 'nullable|exists:asset_types,id',
            'quantity_in_stock' => 'required|integer|min:0',
            'unit_cost'         => 'nullable|numeric|min:0',
            'status'            => 'in:in_stock,low_stock,out_of_stock',
        ]);

        // Persist the new Accessory record in the database.
        Accessory::create($validated);

        // Redirect back to accessories.index (AttachmentController hub) with a success flash message.
        return redirect()->route('accessories.index')
            ->with('success', 'Accessory successfully created!');
    }

    /**
     * Show the form for editing the specified accessory.
     *
     * Redirects authorized users to the unified Attachments & Accessories hub.
     */
    public function edit(Request $request, Accessory $accessory)
    {
        // Deny viewer and staff roles from opening the edit flow.
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        // Redirect to the unified Attachments & Accessories hub where editing happens in modals.
        return redirect()->route('attachments.index', ['tab' => 'accessories']);
    }

    /**
     * Update the specified accessory in storage.
     *
     * Sanitizes name and unit_cost, validates updated attributes, updates Accessory, and redirects.
     */
    public function update(Request $request, Accessory $accessory)
    {
        // Prevent viewer and staff roles from updating accessory records.
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        // Extract all request fields for pre-validation sanitization.
        $input = $request->all();
        // Clean HTML tags and whitespace from the accessory name if present.
        if (isset($input['name'])) {
            $input['name'] = strip_tags(trim($input['name']));
        }
        // Clean currency formatting from string unit_cost inputs prior to numeric validation.
        if (isset($input['unit_cost']) && is_string($input['unit_cost'])) {
            $input['unit_cost'] = trim(str_replace([',', 'â‚±', '$', 'PHP', ' '], '', $input['unit_cost']));
            // Convert blank string to null so nullable numeric validation succeeds.
            if ($input['unit_cost'] === '') {
                $input['unit_cost'] = null;
            }
        }
        // Push sanitized fields back onto the request before calling validate().
        $request->merge($input);

        // Validate updated accessory fields and asset_types foreign key reference.
        $validated = $request->validate([
            'name'              => 'required|string|max:255',
            'asset_type_id'     => 'nullable|exists:asset_types,id',
            'quantity_in_stock' => 'required|integer|min:0',
            'unit_cost'         => 'nullable|numeric|min:0',
            'status'            => 'in:in_stock,low_stock,out_of_stock',
        ]);

        // Apply validated changes to the route-bound Accessory model.
        $accessory->update($validated);

        // Redirect back to accessories.index with confirmation feedback.
        return redirect()->route('accessories.index')
            ->with('success', 'Accessory successfully updated!');
    }

    /**
     * Remove the specified accessory from storage.
     *
     * Deletes the route-bound Accessory record and redirects with a success flash message.
     */
    public function destroy(Request $request, Accessory $accessory)
    {
        // Prevent viewer and staff roles from deleting accessory records.
        if ($request->user() && ($request->user()->isViewer() || $request->user()->hasRole('viewer', 'staff'))) {
            abort(403, 'Unauthorized action.');
        }

        // Delete the Accessory model from storage.
        $accessory->delete();

        // Redirect back to accessories.index with deletion confirmation.
        return redirect()->route('accessories.index')
            ->with('success', 'Accessory successfully deleted!');
    }
}
