<?php

// Declare the Eloquent model namespace for application domain entities.
namespace App\Models;

// Base Eloquent Model class providing database persistence and attribute casting.
use Illuminate\Database\Eloquent\Model;
// Eloquent relationship types linking AssetType up to AssetCategory and down to Asset records.
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Defines a configurable equipment subtype under an AssetCategory (e.g., Generator, Chainsaw, Rescue Boat).
 *
 * Feature flags on AssetType control asset registration behavior and tab workflows across `AssetController`,
 * `AssetTypeController` (`asset-types.*` routes), `AttachmentController`, `OperationalRequirementController`,
 * `SkuGenerator`, and `ArchiveService` (via `\App\Traits\Archivable`).
 */
class AssetType extends Model
{
    // Enable soft-delete archiving, restore tracking, and AuditTrailService logging on archive/restore.
    use \App\Traits\Archivable;

    /**
     * Mass-assignable configuration flags, parent category link, and archive metadata.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'category_id',                       // Optional foreign key referencing asset_categories.id (AssetCategory).
        'name',                              // Human-readable subtype name (also synced into AssetNeed::asset_type).
        'serialized',                        // Whether assets of this type require unique serial numbers.
        'borrowable',                        // Whether assets of this type can be deployed/borrowed out.
        'requires_maintenance',              // Whether preventive/corrective maintenance tracking applies.
        'requires_inspection',               // Whether periodic safety inspections apply.
        'has_accessories',                   // Whether accessories can be paired with assets of this type.
        'has_attachments',                   // Whether physical attachments/components can be linked to this type.
        'requires_operational_requirements', // Whether consumables/operational needs are tracked for this type.
        'deleted_by',                        // Foreign key referencing users.id (set automatically by Archivable on soft delete).
        'deletion_reason',                   // Reason recorded when archiving this AssetType via Archivable.
    ];

    /**
     * Attribute type casts converting stored checkbox flags to native booleans and timestamps to Carbon.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'serialized' => 'boolean',                        // Cast serial-number flag to bool.
        'borrowable' => 'boolean',                        // Cast borrowable flag to bool.
        'requires_maintenance' => 'boolean',              // Cast maintenance requirement flag to bool.
        'requires_inspection' => 'boolean',               // Cast inspection requirement flag to bool.
        'has_accessories' => 'boolean',                   // Cast accessories flag to bool.
        'has_attachments' => 'boolean',                   // Cast attachments flag to bool.
        'requires_operational_requirements' => 'boolean', // Cast operational requirements flag to bool.
        'created_at' => 'datetime',                       // Cast creation timestamp to Carbon datetime.
        'updated_at' => 'datetime',                       // Cast update timestamp to Carbon datetime.
    ];

    /**
     * Get the category this type belongs to (inverse of `AssetCategory::types()`).
     */
    public function category(): BelongsTo
    {
        // Links asset_types.category_id to asset_categories.id.
        return $this->belongsTo(AssetCategory::class, 'category_id');
    }

    /**
     * Get all assets of this type (inverse of `Asset::type()`).
     */
    public function assets(): HasMany
    {
        // Links assets.type_id to asset_types.id; eager-loaded in AssetController::index() for the Types tab.
        return $this->hasMany(Asset::class, 'type_id');
    }
}
