<?php
// Eloquent model for general accessory catalog items (managed via AccessoryController & routes('accessories')).

namespace App\Models;

// Base Eloquent Model class for ORM persistence and querying.
use Illuminate\Database\Eloquent\Model;
// BelongsTo relation return type hint for the parent AssetType relationship.
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Represents a catalog Accessory item linked to an AssetType, with stock quantity, unit cost, and receipt attachments.
 */
class Accessory extends Model
{
    // Enables polymorphic proof-of-cost receipts() and cleanup on force deletion (app/Models/Concerns/HasReceipts.php).
    use \App\Models\Concerns\HasReceipts;

    // Columns allowed for mass assignment via create() or update() in AccessoryController.
    protected $fillable = [
        'name',              // Display name of the accessory item
        'asset_type_id',     // Foreign key referencing asset_types.id (AssetType)
        'quantity_in_stock', // Available unit count in inventory
        'unit_cost',         // Cost per unit used in financial/expense reporting
        'status',            // Availability status string
    ];

    // Attribute type casting applied automatically when reading/writing Eloquent attributes.
    protected $casts = [
        'quantity_in_stock' => 'integer',   // Cast stock count to PHP int
        'unit_cost' => 'decimal:2',         // Format monetary unit cost to 2 decimal places
        'created_at' => 'datetime',         // Cast creation timestamp to Carbon instance
        'updated_at' => 'datetime',         // Cast update timestamp to Carbon instance
    ];

    /**
     * Get the asset type this accessory belongs to (references App\Models\AssetType via asset_type_id).
     */
    public function assetType(): BelongsTo
    {
        // Define inverse one-to-many relationship back to AssetType.
        return $this->belongsTo(AssetType::class, 'asset_type_id');
    }
}
