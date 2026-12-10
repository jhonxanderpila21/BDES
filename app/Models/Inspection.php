<?php

// Declare the Eloquent model namespace for application domain entities.
namespace App\Models;

// Trait adding polymorphic proof-of-cost/document `receipts()` relation and force-delete cleanup.
use App\Models\Concerns\HasReceipts;
// Base Eloquent Model class providing database persistence and attribute casting.
use Illuminate\Database\Eloquent\Model;
// Relationship types linking an Inspection to its parent Asset and spawned Maintenance work orders.
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Records a physical safety or readiness inspection performed on an Asset.
 *
 * Managed by `App\Http\Controllers\InspectionController` (`inspection.*` routes, tabbed under
 * `MaintenanceController::index()`), referenced by `DashboardController`, `ReportController`,
 * `NotificationService`, `ArchiveService`, `Maintenance::inspection()`, and `AuditLog::OPERATIONAL_AUDITABLE_TYPES`.
 */
class Inspection extends Model
{
    // Attach polymorphic Receipt support (`HasReceipts`) and soft-delete audit archiving (`Archivable`).
    use HasReceipts, \App\Traits\Archivable;

    /**
     * Mass-assignable columns validated and stored by InspectionController.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'asset_id',        // Foreign key referencing assets.id (the inspected Asset).
        'inspector',       // Name of the inspector (defaults to authenticated user's name if left blank).
        'inspection_date', // Date when the inspection occurred or is scheduled.
        'result',          // Inspection outcome ('passed', 'failed', 'conditional_pass').
        'findings',        // Detailed observations, defects, or compliance remarks from the inspection.
        'next_due_date',   // Optional follow-up inspection date (validated >= inspection_date).
        'status',          // Scheduling status ('scheduled', 'completed', 'overdue').
        'deleted_by',      // Foreign key referencing users.id (set automatically by Archivable on soft delete).
        'deletion_reason', // Reason recorded when archiving this Inspection via Archivable.
    ];

    /**
     * Attribute type casts converting inspection dates and timestamps to Carbon instances.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'inspection_date' => 'date',     // Cast inspection date to Carbon date for dashboard/report queries.
        'next_due_date' => 'date',       // Cast next due date to Carbon date for reminder/schedule displays.
        'created_at' => 'datetime',      // Cast creation timestamp to Carbon datetime.
        'updated_at' => 'datetime',      // Cast update timestamp to Carbon datetime.
    ];

    /**
     * Get the asset being inspected (inverse of `Asset::inspections()`).
     */
    public function asset(): BelongsTo
    {
        // Links inspections.asset_id to assets.id; checked by ArchiveService before permanently deleting an Asset.
        return $this->belongsTo(Asset::class, 'asset_id');
    }

    /**
     * Work orders originating from this inspection (inverse of `Maintenance::inspection()`).
     */
    public function workOrders(): HasMany
    {
        // Links maintenances.inspection_id to inspections.id for follow-up repair tracking.
        return $this->hasMany(Maintenance::class, 'inspection_id');
    }
}
