<?php

// Declare the Eloquent model namespace under App\Models.
namespace App\Models;

// Base Eloquent Model class providing ORM persistence, events, and query builder support.
use Illuminate\Database\Eloquent\Model;
// Eloquent relationship type for many-to-one foreign-key associations (asset, users, inspection).
use Illuminate\Database\Eloquent\Relations\BelongsTo;
// Eloquent relationship type for pivot-table many-to-many associations (assigned personnel).
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
// Eloquent relationship type for one-to-many child associations (maintenance parts).
use Illuminate\Database\Eloquent\Relations\HasMany;
// String helper used to zero-pad auto-generated work order sequence numbers.
use Illuminate\Support\Str;

/**
 * Eloquent model representing a reactive or preventive maintenance work order (`maintenances` table).
 *
 * Connected to MaintenanceController (`routes/web.php` resource `maintenance.*`), ExpenseLedgerService,
 * MaintenanceSchedule::markAsCompleted(), and views under `resources/views/asset-operations/maintenance/`.
 */
class Maintenance extends Model
{
    // Attach polymorphic proof-of-cost receipts (`HasReceipts`) and soft-delete archiving with audit logging (`Archivable`).
    use \App\Models\Concerns\HasReceipts, \App\Traits\Archivable;

    // Whitelist of columns allowed for mass assignment via Maintenance::create() and $maintenance->update().
    protected $fillable = [
        // Auto-generated or manually supplied unique work order identifier (e.g. WO-2026-0001).
        'work_order_number',
        // Foreign key referencing the Asset (`assets.id`) undergoing maintenance.
        'asset_id',
        // Optional foreign key referencing the Inspection (`inspections.id`) that triggered this work order.
        'inspection_id',
        // Work order category (e.g. 'preventive', 'corrective', 'emergency', 'routine').
        'type',
        // Urgency level (e.g. 'low', 'medium', 'high', 'critical').
        'priority',
        // Free-text technician name when work is carried out by an external or named technician.
        'technician',
        // Legacy single-user foreign key (`users.id`) for primary assigned staff; superseded by `assignedPersonnel()`.
        'assigned_to',
        // Target calendar date when the maintenance work is scheduled to occur.
        'scheduled_date',
        // Timestamp recorded when technician work actually begins on the work order.
        'started_at',
        // Estimated time required to complete the work order (stored as string/duration label).
        'estimated_duration',
        // Total labor/repair cost in PHP, aggregated into ExpenseLedgerService and KPI totals.
        'cost',
        // Free-text summary of parts/materials used alongside structured `MaintenancePart` rows.
        'parts_used',
        // General work order instructions, findings, or completion remarks.
        'notes',
        // Workflow status (e.g. 'pending', 'scheduled', 'in_progress', 'completed').
        'status',
        // Timestamp recorded when the work order is marked completed in MaintenanceController::complete().
        'completed_at',
        // Post-repair asset condition assessment recorded upon completion.
        'final_condition',
        // Foreign key (`users.id`) of the officer who verified the completed maintenance / operational status.
        'verified_by',
        // Optional remarks entered by the verifier when signing off on completed work.
        'verification_notes',
        // Timestamp when an authorized officer confirmed the work order via `maintenance.confirm`.
        'confirmed_at',
        // Foreign key (`users.id`) of the officer who confirmed the work order.
        'confirmed_by',
        // Foreign key (`users.id`) populated by `Archivable` when the record is soft-deleted.
        'deleted_by',
        // Archive reason populated by `Archivable` during soft deletion.
        'deletion_reason',
    ];

    // Attribute type casting so dates, timestamps, and monetary amounts serialize consistently in controllers/views.
    protected $casts = [
        // Cast `scheduled_date` column to a Carbon date instance.
        'scheduled_date' => 'date',
        // Cast `started_at` column to a Carbon datetime instance.
        'started_at'     => 'datetime',
        // Cast `completed_at` column to a Carbon datetime instance.
        'completed_at'   => 'datetime',
        // Cast `confirmed_at` column to a Carbon datetime instance.
        'confirmed_at'   => 'datetime',
        // Format `cost` as a decimal string with 2 fractional digits for financial accuracy.
        'cost'           => 'decimal:2',
        // Cast standard Eloquent creation timestamp to Carbon.
        'created_at'     => 'datetime',
        // Cast standard Eloquent update timestamp to Carbon.
        'updated_at'     => 'datetime',
    ];

    /**
     * Register Eloquent model lifecycle hooks.
     */
    protected static function booted(): void
    {
        // Before inserting a new work order, auto-generate a yearly sequential `WO-YYYY-NNNN` number if omitted.
        static::creating(function (Maintenance $maintenance) {
            // Only generate a number when the caller did not explicitly supply `work_order_number`.
            if (empty($maintenance->work_order_number)) {
                // Count existing work orders created in the current year and increment by 1 for the next sequence.
                $count = static::whereYear('created_at', now()->year)->count() + 1;
                // Format as `WO-<year>-<4-digit zero-padded sequence>`, e.g., `WO-2026-0001`.
                $maintenance->work_order_number = 'WO-' . now()->year . '-' . Str::padLeft($count, 4, '0');
            }
        });
    }

    /**
     * Get the asset being maintained
     */
    public function asset(): BelongsTo
    {
        // Link `maintenances.asset_id` back to the parent `Asset` model.
        return $this->belongsTo(Asset::class, 'asset_id');
    }

    /**
     * Primary assigned staff/officer user (backward compatibility)
     */
    public function assignedUser(): BelongsTo
    {
        // Link legacy `maintenances.assigned_to` column to the `User` model.
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * Assigned personnel working on this maintenance work order (multiple)
     */
    public function assignedPersonnel(): BelongsToMany
    {
        // Many-to-many relationship via `maintenance_user` pivot table, updated in MaintenanceController::assignPersonnel().
        return $this->belongsToMany(User::class, 'maintenance_user', 'maintenance_id', 'user_id')
            // Maintain pivot `created_at` and `updated_at` timestamps when personnel are synced.
            ->withTimestamps();
    }

    /**
     * User who confirmed this maintenance work order
     */
    public function confirmedByUser(): BelongsTo
    {
        // Link `maintenances.confirmed_by` to the confirming `User`.
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /**
     * User who verified the operational status / completed maintenance
     */
    public function verifiedByUser(): BelongsTo
    {
        // Link `maintenances.verified_by` to the verifying `User`.
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * Inspection that initiated this work order (if any)
     */
    public function inspection(): BelongsTo
    {
        // Link `maintenances.inspection_id` to the originating `Inspection` record.
        return $this->belongsTo(Inspection::class, 'inspection_id');
    }

    /**
     * Parts and materials consumed during maintenance
     */
    public function parts(): HasMany
    {
        // One-to-many relationship to `MaintenancePart` line items (`maintenance_parts.maintenance_id`).
        return $this->hasMany(MaintenancePart::class, 'maintenance_id');
    }

    /**
     * Check if the work order is confirmed
     */
    public function isConfirmed(): bool
    {
        // A work order is considered confirmed once `confirmed_at` holds a non-null timestamp.
        return !is_null($this->confirmed_at);
    }
}
