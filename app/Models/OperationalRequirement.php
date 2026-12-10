<?php

// Declare the Eloquent model namespace under App\Models.
namespace App\Models;

// Base Eloquent Model class providing ORM persistence, accessors, and serialization.
use Illuminate\Database\Eloquent\Model;
// Eloquent relationship type linking each operational requirement to an AssetType.
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Eloquent model representing a warehouse consumable or operational supply (`operational_requirements` table),
 * such as fuel, batteries, or emergency supplies tied to asset types.
 *
 * Managed by `OperationalRequirementController` (`operational-requirements.*` routes, including `refill` and `consume`)
 * and tracked for restock expenses via `OperationalRequirementRestock` and `ExpenseLedgerService`.
 */
class OperationalRequirement extends Model
{
    // Attach polymorphic proof-of-cost receipts (`HasReceipts`) and soft-delete archiving with audit logging (`Archivable`).
    use \App\Models\Concerns\HasReceipts, \App\Traits\Archivable;

    // Explicitly bind this model to the `operational_requirements` database table.
    protected $table = 'operational_requirements';

    // Columns permitted for mass assignment in `OperationalRequirementController::store()` and `update()`.
    protected $fillable = [
        // Optional foreign key (`asset_types.id`) associating this supply with a specific category of equipment.
        'asset_type_id',
        // Supply name or type (e.g. 'Diesel Fuel', 'AA Batteries', 'Medical Gauze').
        'requirement_type',
        // Measurement unit (e.g. 'Liters', 'pcs', 'boxes').
        'unit',
        // Current stock balance on hand, updated via `refill()` and `consume()`.
        'current_level',
        // Maximum storage capacity ceiling used to cap `refill()` amounts and validate inputs.
        'maximum_capacity',
        // Minimum reserve threshold below/at which `isLowStock()` triggers low-stock warnings.
        'minimum_level',
        // Optional notes or specifications describing the operational supply.
        'description',
        // Foreign key (`users.id`) populated by `Archivable` when the record is soft-deleted.
        'deleted_by',
        // Archive reason populated by `Archivable` during soft deletion.
        'deletion_reason',
    ];

    // Attribute casts for decimal stock precision and Carbon timestamps.
    protected $casts = [
        // Cast `current_level` to a 2-decimal string for accurate fractional quantities.
        'current_level' => 'decimal:2',
        // Cast `maximum_capacity` to a 2-decimal string.
        'maximum_capacity' => 'decimal:2',
        // Cast `minimum_level` to a 2-decimal string.
        'minimum_level' => 'decimal:2',
        // Cast creation timestamp to Carbon.
        'created_at' => 'datetime',
        // Cast update timestamp to Carbon.
        'updated_at' => 'datetime',
    ];

    // Automatically include the computed `using_assets` accessor whenever the model is serialized to JSON/arrays.
    protected $appends = ['using_assets'];

    /**
     * Get the asset type this requirement applies to
     */
    public function assetType(): BelongsTo
    {
        // Link `operational_requirements.asset_type_id` to `AssetType`.
        return $this->belongsTo(AssetType::class, 'asset_type_id');
    }

    /**
     * Get all assets using or requiring this operational supply
     */
    public function getUsingAssetsAttribute()
    {
        // Collect assets linked indirectly through this requirement's `AssetType`.
        $assetsFromType = collect();
        // Reuse eager-loaded `assetType` (and its `assets` relation when loaded) to avoid N+1 queries.
        if ($this->relationLoaded('assetType') && $this->assetType) {
            // Use already-loaded assets if available; otherwise load them with only `id` and `name` of `location`.
            $assetsFromType = $this->assetType->relationLoaded('assets')
                ? $this->assetType->assets
                : $this->assetType->assets()->with('location:id,name')->get();
        } elseif ($this->asset_type_id) {
            // Fall back to querying `Asset` directly by `type_id` if `assetType` was not eager-loaded.
            $assetsFromType = Asset::where('type_id', $this->asset_type_id)->with('location:id,name')->get();
        }

        // Also find assets whose `AssetNeed` rows mention this `requirement_type` name.
        $assetsFromNeeds = AssetNeed::where('requirement', 'like', '%' . $this->requirement_type . '%')
            // Eager-load each need's parent asset and its location summary.
            ->with(['asset.location:id,name'])
            ->get()
            // Extract the related `Asset` model from each `AssetNeed`.
            ->pluck('asset')
            // Drop null entries in case an `AssetNeed` references a soft-deleted/missing asset.
            ->filter();

        // Merge both sources, deduplicate by asset ID, and re-index keys cleanly.
        return $assetsFromType->concat($assetsFromNeeds)->unique('id')->values();
    }

    /**
     * Get the restock history entries for this operational requirement, newest first.
     */
    public function restocks(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        // One-to-many relationship to `OperationalRequirementRestock`, ordered by most recent `created_at`.
        return $this->hasMany(OperationalRequirementRestock::class, 'operational_requirement_id')->latest();
    }

    /**
     * Check whether the current stock level has reached or fallen below the minimum reserve threshold.
     */
    public function isLowStock(): bool
    {
        // Compare current balance against configured minimum reserve level.
        return $this->current_level <= $this->minimum_level;
    }

    /**
     * Add stock, capped at the maximum capacity.
     */
    public function refill(float $amount): void
    {
        // Increase `current_level` by `$amount` without exceeding `maximum_capacity` (called by `OperationalRequirementController::refill()`).
        $this->current_level = min($this->current_level + $amount, $this->maximum_capacity);
        // Persist the updated stock balance to `operational_requirements`.
        $this->save();
    }

    /**
     * Use up stock, floored at zero.
     */
    public function consume(float $amount): void
    {
        // Deduct `$amount` from `current_level` without dropping below 0 (called by `OperationalRequirementController::consume()`).
        $this->current_level = max($this->current_level - $amount, 0);
        // Persist the updated stock balance to `operational_requirements`.
        $this->save();
    }
}
