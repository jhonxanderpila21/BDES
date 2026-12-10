<?php

// Declare the service namespace for preventive maintenance scheduling calculations.
namespace App\Services;

// Import Carbon for date arithmetic and start-of-day status boundary comparisons.
use Carbon\Carbon;

/**
 * Domain service calculating preventive maintenance due dates, intervals, and status escalation.
 *
 * Used by App\Models\MaintenanceSchedule (auto-computing next_due_date and status),
 * MaintenanceController, MaintenanceScheduleController, NotificationService, and
 * StoreMaintenanceScheduleRequest / UpdateMaintenanceScheduleRequest.
 */
class MaintenanceScheduleService
{
    // Status when the next due date is still in the future.
    public const STATUS_MONITORING = 'Monitoring Only';
    // Status when the schedule has reached its due date and is within the grace period.
    public const STATUS_DUE = 'Maintenance Due';
    // Status when the schedule has passed its due date plus GRACE_PERIOD_DAYS.
    public const STATUS_OVERDUE = 'Overdue';
    // Legacy/alias constant mapping OK state to STATUS_MONITORING.
    public const STATUS_OK = self::STATUS_MONITORING;

    // Supported recurring schedule frequency labels.
    public const INTERVAL_MONTHLY = 'Monthly';
    public const INTERVAL_QUARTERLY = 'Quarterly';
    public const INTERVAL_YEARLY = 'Yearly';

    /**
     * Number of grace period days before an asset becomes Overdue.
     */
    public const GRACE_PERIOD_DAYS = 7;

    /**
     * Calculate the next due date based on the last maintenance date and interval.
     *
     * Called by MaintenanceSchedule model hooks when saving or completing a schedule.
     */
    public static function calculateNextDueDate(Carbon $lastMaintenanceDate, int $intervalDays): Carbon
    {
        // Copy the Carbon instance so the caller's original date is not mutated, then add interval days.
        return $lastMaintenanceDate->copy()->addDays($intervalDays);
    }

    /**
     * Derive the status based on the next due date compared to a reference date (usually today).
     *
     * Returns Monitoring Only before due date, Maintenance Due within the 7-day grace window,
     * and Overdue once past due + GRACE_PERIOD_DAYS.
     */
    public static function deriveStatus(Carbon $nextDueDate, ?Carbon $referenceDate = null): string
    {
        // Normalize both dates to midnight (startOfDay) for deterministic day-level comparisons.
        $today = $referenceDate ? $referenceDate->copy()->startOfDay() : Carbon::now()->startOfDay();
        $due = $nextDueDate->copy()->startOfDay();

        // Schedule is not yet due if today is strictly before the due date.
        if ($today->lt($due)) {
            return self::STATUS_MONITORING;
        }

        // Calculate the exact date when the 7-day grace window expires.
        $overdueDate = $due->copy()->addDays(self::GRACE_PERIOD_DAYS);

        // Escalate to Overdue once today reaches or exceeds the grace-period cutoff.
        if ($today->gte($overdueDate)) {
            return self::STATUS_OVERDUE;
        }

        // Today is between due date (inclusive) and overdue date (exclusive).
        return self::STATUS_DUE;
    }

    /**
     * Get default interval days for interval types.
     *
     * Maps named interval presets (Monthly, Quarterly, Yearly) to day counts.
     */
    public static function getDefaultDaysForInterval(string $intervalType): int
    {
        // Return standard day count for each interval preset, defaulting to 30 days.
        return match ($intervalType) {
            self::INTERVAL_MONTHLY => 30,
            self::INTERVAL_QUARTERLY => 90,
            self::INTERVAL_YEARLY => 365,
            default => 30,
        };
    }

    /**
     * Get all valid interval types.
     *
     * Used by MaintenanceController and MaintenanceSchedule FormRequests for dropdowns/validation.
     */
    public static function intervalTypes(): array
    {
        // Return canonical list of recurring schedule interval names.
        return [
            self::INTERVAL_MONTHLY,
            self::INTERVAL_QUARTERLY,
            self::INTERVAL_YEARLY,
        ];
    }

    /**
     * Get all valid statuses.
     *
     * Used by MaintenanceController and MaintenanceSchedule query scopes/filters.
     */
    public static function statuses(): array
    {
        // Return canonical list of maintenance schedule status strings.
        return [
            self::STATUS_MONITORING,
            self::STATUS_DUE,
            self::STATUS_OVERDUE,
        ];
    }
}