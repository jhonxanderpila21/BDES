<?php

// Declare the controller namespace under App\Http\Controllers
namespace App\Http\Controllers;

// Import Eloquent models and services used for facility management and asset relocation auditing
use App\Models\Asset;
use App\Models\Location;
use App\Services\AuditTrailService;
// Import Request and DB facade for transactional asset relocation
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Resource controller for Locations & Storage Facilities (routes/web.php: locations.* and locations.relocate-asset).
 * Handles facility CRUD (admin-only mutations) and single/batch asset relocation between storage locations with audit logging.
 */
class LocationController extends Controller
{
    /**
     * Display a listing of locations.
     * Handles GET /locations (route 'locations.index') and renders resources/views/tracking-and-reporting/locations/index.blade.php.
     */
    public function index(Request $request)
    {
        // Eager-load each location's assets (with category and type) ordered by name, plus total and available asset counts
        $query = Location::with([
            'assets' => function ($q) {
                $q->with(['category', 'type'])->orderBy('name');
            }
        ])->withCount([
            'assets',
            // Aliased count for assets at this facility whose status is 'available'
            'assets as available_assets_count' => function ($q) {
                $q->where('status', 'available');
            }
        ]);

        // Apply free-text search across location name, address, and facility type
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('address', 'like', "%{$search}%")
                  ->orWhere('type', 'like', "%{$search}%");
            });
        }

        // Filter by one or more facility types using Controller::filterValues()
        if ($types = $this->filterValues($request, 'type')) {
            $query->whereIn('type', $types);
        }

        // Apply quick-filter tabs/cards (locations holding assets, locations with ready/available assets, or sorted by capacity)
        $filter = $request->input('filter');
        if ($filter === 'assets_kept') {
            $query->has('assets');
        } elseif ($filter === 'ready') {
            $query->whereHas('assets', function ($q) {
                $q->where('status', 'available');
            });
        } elseif ($filter === 'capacity') {
            $query->orderByDesc('storage_capacity');
        }

        // Paginate locations alphabetically (10 per page) while retaining active search/filter query parameters
        $locations = $query->orderBy('name')->paginate(10)->withQueryString();

        // Compute top-level KPI summary cards for the Locations page
        $stats = [
            'total_locations'    => Location::count(),
            'total_assets'       => \App\Models\Asset::whereNotNull('location_id')->count(),
            'available_assets'   => \App\Models\Asset::whereNotNull('location_id')->where('status', 'available')->count(),
            'total_capacity'     => Location::sum('storage_capacity'),
        ];

        // Load lightweight list of all locations (with asset counts) to populate relocation destination dropdowns
        $allLocations = Location::withCount('assets')->orderBy('name')->get(['id', 'name', 'type', 'storage_capacity']);

        // Render the locations index Blade view with paginated locations, dropdown dataset, and summary stats
        return view('tracking-and-reporting.locations.index', [
            'locations'    => $locations,
            'allLocations' => $allLocations,
            'stats'        => $stats,
        ]);
    }

    /**
     * Store a newly created location in storage.
     * Handles POST /locations (route 'locations.store'), restricted to administrator users.
     */
    public function store(Request $request)
    {
        // Reject non-admin or unauthenticated users with HTTP 403
        if (!$request->user() || !$request->user()->isAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        // Sanitize text fields (name, type, address) by stripping HTML tags and trimming whitespace
        $input = $request->all();
        if (isset($input['name'])) {
            $input['name'] = strip_tags(trim($input['name']));
        }
        if (isset($input['type'])) {
            $input['type'] = strip_tags(trim($input['type']));
        }
        if (isset($input['address'])) {
            $input['address'] = strip_tags(trim($input['address']));
        }
        // Merge sanitized values back into the Request before validation
        $request->merge($input);

        // Validate unique facility name, optional type/address, and non-negative integer storage capacity
        $validated = $request->validate([
            'name'             => 'required|string|max:255|unique:locations,name',
            'type'             => 'nullable|string|max:100',
            'address'          => 'nullable|string|max:255',
            'storage_capacity' => 'nullable|integer|min:0',
        ]);

        // Persist the new Location record
        $created = Location::create($validated);

        // Support inline location creation from the Add Asset modal by redirecting back to assets.index and pre-selecting the new location
        if ($request->input('return_to') === 'assets') {
            return redirect()->route('assets.index', [
                'tab'                  => 'assets',
                'reopen_add_asset'     => 1,
                'selected_location_id' => $created->id,
            ])->with('success', 'Location successfully created!');
        }

        // Default redirect back to the locations index page with a flash success banner
        return redirect()->route('locations.index')
            ->with('success', 'Location successfully created!');
    }

    /**
     * Update the specified location in storage.
     * Handles PUT/PATCH /locations/{location} (route 'locations.update'), restricted to admins.
     */
    public function update(Request $request, Location $location)
    {
        // Reject non-admin or unauthenticated users with HTTP 403
        if (!$request->user() || !$request->user()->isAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        // Sanitize text inputs before validation
        $input = $request->all();
        if (isset($input['name'])) {
            $input['name'] = strip_tags(trim($input['name']));
        }
        if (isset($input['type'])) {
            $input['type'] = strip_tags(trim($input['type']));
        }
        if (isset($input['address'])) {
            $input['address'] = strip_tags(trim($input['address']));
        }
        $request->merge($input);

        // Validate fields while ignoring the current location's ID in the unique name rule
        $validated = $request->validate([
            'name'             => 'required|string|max:255|unique:locations,name,' . $location->id,
            'type'             => 'nullable|string|max:100',
            'address'          => 'nullable|string|max:255',
            'storage_capacity' => 'nullable|integer|min:0',
        ]);

        // Update the Location record with validated attributes
        $location->update($validated);

        // Redirect back to the locations listing with confirmation message
        return redirect()->route('locations.index')
            ->with('success', 'Location successfully updated!');
    }

    /**
     * Display the specified location with its assets.
     * Handles GET /locations/{location} (route 'locations.show') for JSON modal inspection or deep-link redirect.
     */
    public function show(Request $request, Location $location)
    {
        // Eager-load assigned assets (with category and type) and compute total/available asset counts
        $location->load([
            'assets' => function ($q) {
                $q->with(['category', 'type'])->orderBy('name');
            }
        ])->loadCount([
            'assets',
            'assets as available_assets_count' => function ($q) {
                $q->where('status', 'available');
            }
        ]);

        // Return full Location JSON payload when requested by modal AJAX calls
        if ($request->wantsJson()) {
            return response()->json($location);
        }

        // For standard browser visits, redirect to locations.index and auto-open the location detail modal
        return redirect()->route('locations.index', ['view_location' => $location->id]);
    }

    /**
     * Remove the specified location from storage.
     * Handles DELETE /locations/{location} (route 'locations.destroy'), restricted to admins and blocked if assets remain inside.
     */
    public function destroy(Request $request, Location $location)
    {
        // Reject non-admin or unauthenticated users with HTTP 403
        if (!$request->user() || !$request->user()->isAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        // Prevent deletion if any Asset records currently reference this location to avoid orphaned assignments
        if ($location->assets()->exists()) {
            $count = $location->assets()->count();
            return redirect()->route('locations.index')
                ->with('error', "Cannot delete location \"{$location->name}\" because {$count} asset(s) are currently kept in it. Please relocate or reassign the assets first.");
        }

        // Delete the empty Location record
        $location->delete();

        // Redirect back to locations.index with a flash success message
        return redirect()->route('locations.index')
            ->with('success', 'Location successfully deleted!');
    }

    /**
     * Relocate one or more assets to another facility.
     * Handles POST /locations/relocate-asset (route 'locations.relocate-asset').
     */
    public function relocateAsset(Request $request)
    {
        // Retrieve the authenticated user and ensure they have editor permissions (not viewer or staff)
        $user = $request->user();
        if (!$user || $user->isViewer() || $user->hasRole('viewer', 'staff')) {
            abort(403, 'Unauthorized action. Read-only users cannot relocate assets.');
        }

        // Support both single asset_id and array asset_ids by normalizing single-item requests into an array
        if ($request->has('asset_id') && !$request->has('asset_ids')) {
            $request->merge(['asset_ids' => [$request->input('asset_id')]]);
        }

        // Validate target asset IDs, destination location_id, optional relocation reason notes, and redirect preference
        $validated = $request->validate([
            'asset_ids'        => 'required|array|min:1',
            'asset_ids.*'      => 'required|exists:assets,id',
            'location_id'      => 'required|exists:locations,id',
            'notes'            => 'nullable|string|max:500',
            'return_to_source' => 'nullable|boolean',
        ]);

        // Load the destination Location or fail with 404
        $newLocation = Location::findOrFail($validated['location_id']);
        // Format optional relocation reason text for audit trail descriptions
        $notes = trim($validated['notes'] ?? '');
        $notesSuffix = $notes !== '' ? " Reason: {$notes}" : '';

        // Track how many assets actually changed location, their codes for feedback, and the first source facility ID
        $relocatedCount = 0;
        $relocatedCodes = [];
        $firstSourceLocationId = null;

        // Execute all asset location updates and audit logs atomically inside a database transaction
        DB::transaction(function () use ($validated, $newLocation, $notesSuffix, $user, &$relocatedCount, &$relocatedCodes, &$firstSourceLocationId) {
            // Fetch all targeted assets along with their current location relation
            $assets = Asset::with('location')->whereIn('id', $validated['asset_ids'])->get();

            foreach ($assets as $asset) {
                // Skip assets that are already stored at the selected destination location
                if ($asset->location_id == $newLocation->id) {
                    continue;
                }

                // Capture the previous location before updating so we can redirect back to source or log the transfer origin
                $oldLocation = $asset->location;
                if (!$firstSourceLocationId && $oldLocation) {
                    $firstSourceLocationId = $oldLocation->id;
                }

                $oldLocationName = $oldLocation ? $oldLocation->name : 'Unassigned';
                $oldValues = ['location_id' => $asset->location_id];

                // Update the asset's location_id foreign key to the destination facility
                $asset->update(['location_id' => $newLocation->id]);
                $newValues = ['location_id' => $newLocation->id];

                // Record the relocation event in AuditTrailService for asset history tracking
                AuditTrailService::log(
                    'location_changed',
                    $asset,
                    "Asset [{$asset->code} - {$asset->name}] relocated from '{$oldLocationName}' to '{$newLocation->name}'.{$notesSuffix}",
                    $oldValues,
                    $newValues,
                    $user->id
                );

                // Increment counter and collect asset code for the confirmation banner
                $relocatedCount++;
                $relocatedCodes[] = $asset->code;
            }
        });

        // Warn the user if all selected assets were already at the target facility
        if ($relocatedCount === 0) {
            return redirect()->back()->with('warning', "Selected asset(s) are already stored at {$newLocation->name}.");
        }

        // Format asset codes concisely when 3 or fewer were moved, or show total count for larger batches
        $codesStr = count($relocatedCodes) <= 3 
            ? implode(', ', $relocatedCodes) 
            : count($relocatedCodes) . ' assets';

        // Determine whether to re-open the source facility modal or the destination facility modal after redirect
        $returnLocationId = (!empty($validated['return_to_source']) && $firstSourceLocationId)
            ? $firstSourceLocationId
            : $newLocation->id;

        // Redirect to locations.index with the selected facility modal open and a success banner
        return redirect()->route('locations.index', ['view_location' => $returnLocationId])
            ->with('success', "Asset ({$codesStr}) successfully relocated to {$newLocation->name}!");
    }
}
