<?php

// Declare the Eloquent model namespace under App\Models.
namespace App\Models;

// Base Eloquent Model class providing ORM persistence and lifecycle hooks.
use Illuminate\Database\Eloquent\Model;
// Eloquent relationship type linking each part line item back to its parent Maintenance work order.
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Eloquent model representing a spare part or material line item used in a `Maintenance` work order (`maintenance_parts` table).
 *
 * Populated and queried by `MaintenanceController` (including the parts selector built from `Attachment` and `AssetAccessory` inventory).
 */
class MaintenancePart extends Model
{
    // Columns permitted for mass assignment when creating or updating part line items.
    protected $fillable = [
        // Foreign key (`maintenances.id`) of the parent maintenance work order.
        'maintenance_id',
        // Source inventory category ('attachment', 'accessory', or null for custom/non-inventory parts).
        'inventory_type',
        // Primary key of the linked `Attachment` or `AssetAccessory` record when `inventory_type` is set.
        'inventory_id',
        // Display name of the part consumed (either copied from inventory or manually entered).
        'part_name',
        // Number of units consumed during maintenance.
        'quantity',
        // Unit of measure (e.g. 'pcs', 'liters', 'meters').
        'unit',
        // Unit cost of the part in PHP.
        'unit_cost',
        // Line-item total cost (`quantity * unit_cost`), auto-computed on save if omitted.
        'total_cost',
    ];

    // Attribute casts ensuring numeric precision and Carbon timestamps.
    protected $casts = [
        // Cast `quantity` to integer for stock arithmetic and display.
        'quantity'   => 'integer',
        // Format `unit_cost` as a decimal with 2 decimal places.
        'unit_cost'  => 'decimal:2',
        // Format `total_cost` as a decimal with 2 decimal places.
        'total_cost' => 'decimal:2',
        // Cast creation timestamp to Carbon.
        'created_at' => 'datetime',
        // Cast update timestamp to Carbon.
        'updated_at' => 'datetime',
    ];

    /**
     * Register Eloquent model lifecycle hooks.
     */
    protected static function booted(): void
    {
        // Automatically compute `total_cost` before saving if it was not explicitly provided.
        static::saving(function (MaintenancePart $part) {
            // Preserve explicit `total_cost` values; otherwise calculate from `quantity * unit_cost`.
            if (empty($part->total_cost)) {
                // Multiply quantity by unit cost and round to 2 decimal places for PHP currency precision.
                $part->total_cost = round((float) $part->quantity * (float) $part->unit_cost, 2);
            }
        });
    }

    /**
     * Get the parent maintenance work order that consumed this part.
     */
    public function maintenance(): BelongsTo
    {
        // Inverse one-to-many relationship back to `Maintenance`.
        return $this->belongsTo(Maintenance::class, 'maintenance_id');
    }

    /**
     * Resolve the source inventory item if linked
     */
    public function getInventoryItemAttribute()
    {
        // When sourced from the `attachments` table, look up and return the corresponding `Attachment` model.
        if ($this->inventory_type === 'attachment' && $this->inventory_id) {
            return Attachment::find($this->inventory_id);
        }

        // When sourced from `asset_accessories`, look up and return the corresponding `AssetAccessory` model.
        if ($this->inventory_type === 'accessory' && $this->inventory_id) {
            return AssetAccessory::find($this->inventory_id);
        }

        // Return null for ad-hoc/manual parts that are not linked to an inventory table.
        return null;
    }
}

