<?php

// Declare the Eloquent model namespace under App\Models.
namespace App\Models;/*  */

// Domain service responsible for due-date calculation and status derivation ('Monitoring Only', 'Maintenance Due', 'Overdue').
use App\Services\MaintenanceScheduleService;
// Carbon date/time library used for schedule completion dates.
use Carbon\Carbon;
// Base Eloquent Model class providing ORM persistence and lifecycle events.
use Illuminate\Database\Eloquent\Model;
// Eloquent relationship type linking each schedule to its target Asset.
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Eloquent model representing a recurring preventive maintenance schedule (`maintenance_schedules` table).
 *
 * Managed by `MaintenanceScheduleController` (`maintenance-schedules.*` routes) and displayed alongside work orders
 * in `MaintenanceController::index()` and `NotificationService` alerts for due/overdue schedules.
 */
class MaintenanceSchedule extends Model
{
    // Attach polymorphic proof-of-cost receipts (`HasReceipts`) and soft-delete archiving with audit trail (`Archivable`).
    use \App\Models\Concerns\HasReceipts, \App\Traits\Archivable;

    // Columns permitted for mass assignment via StoreMaintenanceScheduleRequest / UpdateMaintenanceScheduleRequest.
    protected $fillable = [
        // Foreign key (`assets.id`) of the asset covered by this preventive schedule.
        'asset_id',
        // Denormalized asset type name copied from `$asset->type->name` in `MaintenanceScheduleController` for filtering.
        'asset_type',
        // Description of the recurring preventive task (e.g. 'Oil Change', 'Pressure Check').
        'maintenance_task',
        // Interval category ('Monthly', 'Quarterly', 'Yearly') defined in `MaintenanceScheduleService`.
        'interval_type',
        // Recurrence frequency in days used to compute `next_due_date` from `last_maintenance_date`.
        'interval_days',
        // Date of the most recent completed maintenance; serves as the anchor for `next_due_date`.
        'last_maintenance_date',
        // Foreign key (`users.id`) populated by `Archivable` when the schedule is soft-deleted.
        'deleted_by',
        // Archive reason populated by `Archivable` during soft deletion.
        'deletion_reason',
    ];

    // Attribute casts for date comparisons in `MaintenanceScheduleService` and serialization.
    protected $casts = [
        // Cast `last_maintenance_date` to a Carbon date instance.
        'last_maintenance_date' => 'date',
        // Cast `next_due_date` to a Carbon date instance for `deriveStatus()`.
        'next_due_date' => 'date',
        // Cast creation timestamp to Carbon.
        'created_at' => 'datetime',
        // Cast update timestamp to Carbon.
        'updated_at' => 'datetime',
    ];

    /**
     * Boot the model.
     */
    protected static function booted(): void
    {
        // Before saving (create or update), always recalculate `next_due_date` and `status` from the current anchor date and interval.
        static::saving(function (MaintenanceSchedule $schedule) {
            // Compute the next scheduled maintenance date by adding `interval_days` to `last_maintenance_date`.
            $schedule->next_due_date = MaintenanceScheduleService::calculateNextDueDate(
                $schedule->last_maintenance_date,
                $schedule->interval_days
            );

            // Derive status ('Monitoring Only', 'Maintenance Due', or 'Overdue') relative to today and the 7-day grace period.
            $schedule->status = MaintenanceScheduleService::deriveStatus(
                $schedule->next_due_date
            );
        });
    }

    /**
     * Get the asset this schedule belongs to.
     */
    public function asset(): BelongsTo
    {
        // Link `maintenance_schedules.asset_id` to the parent `Asset` model.
        return $this->belongsTo(Asset::class, 'asset_id');
    }

    /**
     * Refresh the status dynamically against current date.
     * Returns true if status was changed and saved.
     */
    public function refreshStatus(): bool
    {
        // Re-evaluate the schedule's status against today's date (called on page load in `MaintenanceController::index()`).
        $newStatus = MaintenanceScheduleService::deriveStatus($this->next_due_date);
        // Only persist when the derived status actually differs from the stored column value.
        if ($this->status !== $newStatus) {
            // Assign the updated status string.
            $this->status = $newStatus;
            $this->saveQuietly(); // avoid triggering full saving hooks to prevent updated_at churn
            // Indicate to caller that a status transition was persisted.
            return true;
        }
        // No status change occurred.
        return false;
    }

    /**
     * Mark the maintenance as completed.
     */
    public function markAsCompleted(Carbon $date, ?string $technician = null, ?string $notes = null, ?float $cost = null): Maintenance
    {
        // 1. Update this schedule
        // Advance `last_maintenance_date` to the completion date (copied to prevent mutating caller's Carbon instance).
        $this->last_maintenance_date = $date->copy();
        $this->save(); // will recalculate next_due_date and status via boot hook

        // 2. Create the historical record in the reactive maintenance table
        // Insert a completed preventive `Maintenance` work order so repair history and `ExpenseLedgerService` capture the event.
        return Maintenance::create([
            // Link the generated work order to the same asset.
            'asset_id' => $this->asset_id,
            // Classify the work order as 'preventive'.
            'type' => 'preventive',
            // Record the technician or authenticated user name passed from `MaintenanceScheduleController::complete()`.
            'technician' => $technician,
            // Store the completion date as the scheduled date in `Y-m-d` format.
            'scheduled_date' => $date->format('Y-m-d'),
            // Combine the preventive task name with any optional completion notes.
            'notes' => trim("Completed preventive maintenance: {$this->maintenance_task}\n{$notes}"),
            // Mark the generated work order immediately as 'completed'.
            'status' => 'completed',
            // Record the completion timestamp.
            'completed_at' => $date,
            // Store positive cost values, or null if no cost was incurred.
            'cost' => $cost > 0 ? $cost : null,
        ]);
    }

    /**
     * Check if the schedule requires attention.
     */
    public function isCritical(): bool
    {
        // Return true when the schedule is either 'Maintenance Due' or 'Overdue'.
        return in_array($this->status, [
            MaintenanceScheduleService::STATUS_DUE,
            MaintenanceScheduleService::STATUS_OVERDUE,
        ]);
    }
}
