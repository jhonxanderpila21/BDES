<?php

// Declare the service namespace for AssetNeed status and unit rules.
namespace App\Services;

/**
 * Domain service encapsulating status derivation and unit constants for AssetNeed records.
 *
 * Consumed by App\Models\AssetNeed (automatic status sync and query scopes),
 * AssetNeedController, OperationalRequirementController, and FormRequests
 * (StoreAssetNeedRequest / UpdateAssetNeedRequest).
 */
class AssetNeedStatusService
{
    /**
     * Valid status values.
     */
    // Stock/level is at or above minimum threshold; routine monitoring only.
    public const STATUS_MONITORING = 'Monitoring Only';
    // Stock/level dropped below minimum threshold (> 0); replenishment or servicing needed.
    public const STATUS_REQUIRES_MAINTENANCE = 'Requires Maintenance';
    // Stock/level hit zero; equipment/need is actively under maintenance or depleted.
    public const STATUS_UNDER_MAINTENANCE = 'Under Maintenance';

    /**
     * Derive the asset need status from level values.
     *
     * Business rules:
     *  - current_level == 0                             → Under Maintenance
     *  - current_level < minimum_level (and > 0)        → Requires Maintenance
     *  - current_level >= minimum_level                 → Monitoring Only
     */
    public static function deriveStatus(
        float $currentLevel,
        float $minimumLevel,
        float $maximumCapacity
    ): string {
        // Zero current level immediately places the need into Under Maintenance.
        if ($currentLevel == 0) {
            return self::STATUS_UNDER_MAINTENANCE;
        }

        // Positive level below minimum threshold flags Requires Maintenance.
        if ($currentLevel < $minimumLevel) {
            return self::STATUS_REQUIRES_MAINTENANCE;
        }

        // Level meets or exceeds minimum threshold; only monitoring is required.
        return self::STATUS_MONITORING;
    }

    /**
     * Get all valid status values.
     *
     * Used by AssetNeedController and OperationalRequirementController to populate filters/badges.
     */
    public static function statuses(): array
    {
        // Return canonical list of AssetNeed status strings.
        return [
            self::STATUS_MONITORING,
            self::STATUS_REQUIRES_MAINTENANCE,
            self::STATUS_UNDER_MAINTENANCE,
        ];
    }

    /**
     * Get all valid unit values.
     *
     * Used by StoreAssetNeedRequest, UpdateAssetNeedRequest, and OperationalRequirementController
     * to validate and render measurement unit options.
     */
    public static function units(): array
    {
        // Return supported measurement units for operational needs/supplies.
        return ['Liters', 'Units'];
    }
}