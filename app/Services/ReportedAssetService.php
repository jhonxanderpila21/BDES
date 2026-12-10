<?php

// Declare the service namespace for Reported Asset status workflow and UI badge mappings.
namespace App\Services;

/**
 * Defines valid statuses, reported incident types, allowed state transitions, and `<x-badge>` UI variants
 * for `App\Models\ReportedAsset`.
 *
 * Connected to `ReportedAsset` model (`transitionTo()`, `isOpen()`), `Asset` (`getHasOpenReportAttribute()`),
 * `ReportedAssetController`, `StoreReportedAssetRequest`, `UpdateReportedAssetRequest`, and Blade views
 * `resources/views/asset-operations/reported-assets/index.blade.php` & `show.blade.php`.
 */
class ReportedAssetService
{
    // --- Status Constants ---
    // Newly filed issue report awaiting triage.
    public const STATUS_PENDING = 'Pending';
    // Report queued for supervisory or technical review.
    public const STATUS_FOR_REVIEW = 'For Review';
    // Report actively being investigated or repaired (e.g. linked to Maintenance).
    public const STATUS_ONGOING = 'Ongoing';
    // Legacy escalated status normalized to `STATUS_ONGOING` by `ReportedAssetController::index()`.
    public const STATUS_ESCALATED = 'Escalated';
    // Terminal resolution status once the reported issue is addressed.
    public const STATUS_DONE = 'Done';
    // Legacy closed status normalized to `STATUS_DONE` by `ReportedAssetController::index()`.
    public const STATUS_CLOSED = 'Closed';

    // --- Reported Type Constants ---
    // Physical damage to the equipment.
    public const TYPE_DAMAGE = 'Damage';
    // Missing or unaccounted-for equipment/component.
    public const TYPE_MISSING = 'Missing';
    // Operational failure or erratic equipment behavior.
    public const TYPE_MALFUNCTION = 'Malfunction';
    // Preventive or corrective maintenance request.
    public const TYPE_MAINTENANCE = 'Maintenance';
    // Request to replace worn-out or irreparable equipment.
    public const TYPE_REPLACEMENT = 'Replacement';
    // Any other incident category not covered above.
    public const TYPE_OTHER = 'Other';

    /**
     * Valid status transition map.
     * Each key maps to an array of statuses it can transition TO.
     */
    // Enforced by `ReportedAsset::transitionTo()` and surfaced to dropdowns via `allowedNextStatuses()`.
    public const VALID_TRANSITIONS = [
        self::STATUS_PENDING     => [self::STATUS_FOR_REVIEW, self::STATUS_ONGOING],
        self::STATUS_FOR_REVIEW  => [self::STATUS_ONGOING],
        self::STATUS_ONGOING     => [self::STATUS_DONE],
        self::STATUS_DONE        => [], // Terminal state
    ];

    /**
     * Check if a status transition is valid.
     */
    public static function isValidTransition(string $from, string $to): bool
    {
        // Look up allowed target statuses for `$from` and perform strict membership check.
        $allowed = self::VALID_TRANSITIONS[$from] ?? [];
        return in_array($to, $allowed, true);
    }

    /**
     * Get the list of statuses a given status can transition to.
     */
    public static function allowedNextStatuses(string $currentStatus): array
    {
        // Used in `ReportedAssetController::show()` to populate valid status actions on the detail view.
        return self::VALID_TRANSITIONS[$currentStatus] ?? [];
    }

    /**
     * Get all valid reported types.
     */
    public static function reportedTypes(): array
    {
        // Used by `StoreReportedAssetRequest`, `UpdateReportedAssetRequest`, and `ReportedAssetController::index()` filters.
        return [
            self::TYPE_DAMAGE,
            self::TYPE_MISSING,
            self::TYPE_MALFUNCTION,
            self::TYPE_MAINTENANCE,
            self::TYPE_REPLACEMENT,
            self::TYPE_OTHER,
        ];
    }

    /**
     * Get all valid statuses.
     */
    public static function statuses(): array
    {
        // Return active workflow statuses (excluding legacy `STATUS_ESCALATED` and `STATUS_CLOSED`).
        return [
            self::STATUS_PENDING,
            self::STATUS_FOR_REVIEW,
            self::STATUS_ONGOING,
            self::STATUS_DONE,
        ];
    }

    /**
     * Statuses that indicate an "open" (active/unresolved) report.
     */
    public static function openStatuses(): array
    {
        // Queried by `Asset::getHasOpenReportAttribute()` and `ReportedAsset::isOpen()` to flag assets with active issues.
        return [
            self::STATUS_PENDING,
            self::STATUS_FOR_REVIEW,
            self::STATUS_ONGOING,
        ];
    }

    /**
     * Map a status to a badge variant for the UI.
     */
    public static function statusBadgeVariant(string $status): string
    {
        // Passed to `<x-badge variant="...">` in `reported-assets/index.blade.php` and `reported-assets/show.blade.php`.
        return match ($status) {
            self::STATUS_PENDING     => 'warning',
            self::STATUS_FOR_REVIEW  => 'info',
            self::STATUS_ONGOING     => 'primary',
            self::STATUS_ESCALATED   => 'danger',
            self::STATUS_DONE        => 'success',
            self::STATUS_CLOSED      => 'secondary',
            default                  => 'secondary',
        };
    }

    /**
     * Map a reported type to a badge variant for the UI.
     */
    public static function typeBadgeVariant(string $type): string
    {
        // Passed to `<x-badge variant="...">` in `reported-assets/index.blade.php` and `reported-assets/show.blade.php`.
        return match ($type) {
            self::TYPE_DAMAGE       => 'danger',
            self::TYPE_MISSING      => 'warning',
            self::TYPE_MALFUNCTION  => 'danger',
            self::TYPE_MAINTENANCE  => 'info',
            self::TYPE_REPLACEMENT  => 'warning',
            self::TYPE_OTHER        => 'secondary',
            default                 => 'secondary',
        };
    }
}
