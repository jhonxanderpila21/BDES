<?php
// Eloquent model for per-asset accessory inventory items (managed via AssetAccessoryController & routes('asset-accessories')).

namespace App\Models;

// Service providing status constants and quantity-to-status derivation logic (app/Services/AssetAccessoryService.php).
use App\Services\AssetAccessoryService;
// Base Eloquent Model class.
use Illuminate\Database\Eloquent\Model;
// BelongsTo relation return type hint for the parent Asset.
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Represents an accessory record assigned to a specific Asset, automatically syncing availability status and computing total value.
 */
class AssetAccessory extends Model
{
    // Enables polymorphic proof-of-cost receipts() and force-delete cleanup (app/Models/Concerns/HasReceipts.php).
    use \App\Models\Concerns\HasReceipts;

    // Columns allowed for mass assignment from AssetAccessoryController requests.
    protected $fillable = [
        'asset_id',       // Foreign key referencing assets.id (parent Asset)
        'asset_type',     // Asset type label/identifier associated with the accessory
        'accessory_name', // Name of the accessory item
        'quantity',       // Current stock/unit count attached to the asset
        'unit_cost',      // Cost per individual accessory unit
    ];

    // Attribute type casting applied when accessing or mutating model attributes.
    protected $casts = [
        'quantity' => 'integer',    // Cast unit quantity to integer
        'unit_cost' => 'decimal:2', // Format unit cost to 2 decimal places
        'created_at' => 'datetime', // Cast creation timestamp to Carbon
        'updated_at' => 'datetime', // Cast update timestamp to Carbon
    ];

    // Automatically include the computed `total_value` accessor whenever the model is serialized to array/JSON.
    protected $appends = ['total_value'];

    /**
     * Boot the model and register lifecycle hooks.
     */
    protected static function booted(): void
    {
        // Before saving (insert or update), derive 'Available' or 'Not Available' from quantity via AssetAccessoryService.
        static::saving(function (AssetAccessory $accessory) {
            $accessory->status = AssetAccessoryService::deriveStatus($accessory->quantity);
        });
    }

    /**
     * Get the asset this accessory belongs to (references App\Models\Asset via asset_id).
     */
    public function asset(): BelongsTo
    {
        // Define inverse one-to-many relationship back to Asset.
        return $this->belongsTo(Asset::class, 'asset_id');
    }

    /**
     * Get the computed total value of this accessory inventory (`$model->total_value`).
     */
    public function getTotalValueAttribute(): float
    {
        // Multiply integer quantity by float unit_cost and round to 2 decimal places (currency precision).
        return round($this->quantity * (float) $this->unit_cost, 2);
    }
}
