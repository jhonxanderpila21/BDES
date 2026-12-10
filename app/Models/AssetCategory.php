<?php
// Eloquent model for equipment categories (managed via AssetCategoryController & used by DashboardChartService::assetsByCategory).

namespace App\Models;

// Base Eloquent Model class.
use Illuminate\Database\Eloquent\Model;
// HasMany relation return type hint for child assets and asset types.
use Illuminate\Database\Eloquent\Relations\HasMany;
// Imported SoftDeletes trait (soft-delete behavior itself is included via App\Traits\Archivable).
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Represents a top-level AssetCategory grouping AssetType and Asset records, with archive/restore audit tracking.
 */
class AssetCategory extends Model
{
    // Adds SoftDeletes plus automatic archived/restored AuditTrailService logging and deletedByUser() (app/Traits/Archivable.php).
    use \App\Traits\Archivable;

    // Columns allowed for mass assignment from AssetCategoryController forms.
    protected $fillable = [
        'name',            // Unique category display name (e.g., Transportation, Rescue Equipment)
        'description',     // Optional summary of equipment covered by this category
        'status',          // Lifecycle status (e.g., 'active', queried by DashboardChartService)
        'deleted_by',      // User ID populated by Archivable when archived
        'deletion_reason', // Archival reason populated by Archivable when archived
    ];

    // Attribute type casting for timestamp columns.
    protected $casts = [
        'created_at' => 'datetime', // Cast creation timestamp to Carbon instance
        'updated_at' => 'datetime', // Cast update timestamp to Carbon instance
    ];

    /**
     * Get all assets in this category (references App\Models\Asset via category_id).
     */
    public function assets(): HasMany
    {
        // One-to-many relation linking this category to its Asset records.
        return $this->hasMany(Asset::class, 'category_id');
    }

    /**
     * Get all asset types in this category (references App\Models\AssetType via category_id).
     */
    public function types(): HasMany
    {
        // One-to-many relation linking this category to its AssetType subcategories.
        return $this->hasMany(AssetType::class, 'category_id');
    }
}
