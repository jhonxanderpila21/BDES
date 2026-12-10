<?php

// Declare the Eloquent model namespace for application domain entities.
namespace App\Models;

// Base Eloquent Model class providing database persistence and attribute casting.
use Illuminate\Database\Eloquent\Model;
// Eloquent HasMany relationship type linking a Location to all Assets housed there.
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Represents a physical storage facility, warehouse, or barangay site where Assets are kept.
 *
 * Managed by `App\Http\Controllers\LocationController` (`locations.*` and `locations.relocate-asset` routes),
 * referenced in `AssetController`, `DeploymentController`, `GeneralSearchController`,
 * `resources/views/tracking-and-reporting/locations/index.blade.php`, and archived via `ArchiveService`.
 */
class Location extends Model
{
    // Enable soft-delete archiving, restore tracking, and AuditTrailService logging on archive/restore.
    use \App\Traits\Archivable;

    /**
     * Mass-assignable attributes validated and persisted by LocationController.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',             // Unique name of the storage location or site.
        'type',             // Facility classification (e.g., warehouse, barangay hall, outpost).
        'address',          // Street/purok address or physical placement description.
        'storage_capacity', // Maximum integer unit capacity summed across locations in LocationController::index().
        'deleted_by',       // Foreign key referencing users.id (set automatically by Archivable on soft delete).
        'deletion_reason',  // Reason recorded when archiving this Location via Archivable.
    ];

    /**
     * Attribute type casts for integer storage capacity and Carbon timestamps.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'storage_capacity' => 'integer', // Cast capacity to integer for sum() metrics and utilization UI bars.
        'created_at' => 'datetime',      // Cast creation timestamp to Carbon datetime.
        'updated_at' => 'datetime',      // Cast update timestamp to Carbon datetime.
    ];

    /**
     * Get all assets at this location (inverse of `Asset::location()`).
     */
    public function assets(): HasMany
    {
        // Links assets.location_id to locations.id; checked by LocationController::destroy() and ArchiveService before deletion.
        return $this->hasMany(Asset::class, 'location_id');
    }
}
