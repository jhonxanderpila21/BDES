<?php

// Declare the service namespace so models and controllers can import AssetAccessoryService.
namespace App\Services;

/**
 * Domain helper for AssetAccessory (and Attachment) stock availability status.
 *
 * Used by AssetAccessory model observers/boot hooks to automatically synchronize `status`,
 * and by AssetAccessoryController / AttachmentController for status constants and dropdown options.
 */
class AssetAccessoryService
{
    // Status label stored when accessory stock quantity is greater than zero.
    public const STATUS_AVAILABLE = 'Available';
    // Status label stored when accessory stock quantity is zero or depleted.
    public const STATUS_NOT_AVAILABLE = 'Not Available';

    /**
     * Derive the status based on the available quantity of the accessory.
     *
     * Called automatically on AssetAccessory save/update in App\Models\AssetAccessory.
     *
     * @param int $quantity
     * @return string
     */
    public static function deriveStatus(int $quantity): string
    {
        // Any positive stock quantity marks the accessory as Available; 0 or below marks Not Available.
        return $quantity > 0 ? self::STATUS_AVAILABLE : self::STATUS_NOT_AVAILABLE;
    }

    /**
     * Get all valid statuses.
     *
     * Provides canonical status options for validation rules and filter UIs.
     */
    public static function statuses(): array
    {
        // Return the complete list of supported accessory availability status strings.
        return [
            self::STATUS_AVAILABLE,
            self::STATUS_NOT_AVAILABLE,
        ];
    }
}