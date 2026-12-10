<?php

// Declare the Eloquent model namespace for application domain entities.
namespace App\Models;

// Domain service deriving AssetNeed status strings ('Monitoring Only', 'Requires Maintenance', 'Under Maintenance') from stock levels.
use App\Services\AssetNeedStatusService;
// Base Eloquent Model class providing database persistence, events, and attribute casting.
use Illuminate\Database\Eloquent\Model;
// Eloquent BelongsTo relationship type linking each need entry back to its parent Asset.
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tracks a consumable or operational need tied to a specific Asset (e.g., fuel, oil, batteries, or parts).
 *
 * Managed by `App\Http\Controllers\AssetNeedController` (routes `asset-needs.*`, `asset-needs.replenish`)
 * and unified with `OperationalRequirementController::index()`, linked from `App\Models\Asset::assetNeeds()`,
 * and included in `App\Models\AuditLog::OPERATIONAL_AUDITABLE_TYPES`.
 */
class AssetNeed extends Model
{
    // Enable polymorphic proof-of-cost Receipt attachments (`receipts()` morphMany) via App\Models\Concerns\HasReceipts.
    use \App\Models\Concerns\HasReceipts;

    /**
     * Mass-assignable attributes validated by StoreAssetNeedRequest / UpdateAssetNeedRequest and saved by AssetNeedController.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'asset_id',         // Foreign key referencing assets.id (the Asset that consumes this requirement).
        'asset_type',       // Cached AssetType name synced from $asset->type->name in AssetNeedController::store()/update().
        'requirement',      // Name/label of the operational need (e.g., Diesel Fuel, Engine Oil).
        'unit',             // Measurement unit (e.g., 'Liters', 'Units' from AssetNeedStatusService::units()).
        'maximum_capacity', // Upper stock/tank capacity cap used to clamp replenish() amounts.
        'minimum_level',    // Reorder/warning threshold below which status becomes 'Requires Maintenance'.
        'current_level',    // Current available quantity on hand; 0 triggers 'Under Maintenance'.
    ];

    /**
     * Attribute type casts for decimal precision and timestamps.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'maximum_capacity' => 'decimal:2', // Store/format capacity to 2 decimal places.
        'minimum_level'    => 'decimal:2', // Store/format threshold level to 2 decimal places.
        'current_level'    => 'decimal:2', // Store/format current stock level to 2 decimal places.
        'created_at'       => 'datetime',  // Cast creation timestamp to Carbon datetime.
        'updated_at'       => 'datetime',  // Cast update timestamp to Carbon datetime.
    ];

    /**
     * Boot the model — auto-derive status on create and update.
     */
    protected static function booted(): void
    {
        // Before inserting a new AssetNeed, compute initial status from current/min/max levels.
        static::creating(function (AssetNeed $need) {
            $need->status = AssetNeedStatusService::deriveStatus(
                (float) $need->current_level,
                (float) $need->minimum_level,
                (float) $need->maximum_capacity
            );
        });

        // Before saving updates (including replenish()), recompute status so UI badges always stay accurate.
        static::updating(function (AssetNeed $need) {
            $need->status = AssetNeedStatusService::deriveStatus(
                (float) $need->current_level,
                (float) $need->minimum_level,
                (float) $need->maximum_capacity
            );
        });
    }

    /**
     * Get the parent asset (inverse of `Asset::assetNeeds()`).
     */
    public function asset(): BelongsTo
    {
        // Links asset_needs.asset_id to assets.id.
        return $this->belongsTo(Asset::class, 'asset_id');
    }

    /**
     * Replenish stock, capped at maximum_capacity.
     * Triggers model save which re-derives status via the boot hook.
     */
    public function replenish(float $amount): void
    {
        // Add replenished quantity without exceeding maximum_capacity.
        $this->current_level = min(
            (float) $this->current_level + $amount,
            (float) $this->maximum_capacity
        );
        // Persist the updated level and trigger static::updating() to recalculate $this->status.
        $this->save();
    }

    /**
     * Check if the asset need is in a critical state.
     */
    public function isCritical(): bool
    {
        // Returns true when stock is depleted ('Under Maintenance') or below minimum_level ('Requires Maintenance').
        return in_array($this->status, [
            AssetNeedStatusService::STATUS_REQUIRES_MAINTENANCE,
            AssetNeedStatusService::STATUS_UNDER_MAINTENANCE,
        ]);
    }
}
