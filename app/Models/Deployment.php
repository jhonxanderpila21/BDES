<?php

// Declare the Eloquent model namespace for application domain entities.
namespace App\Models;

// Trait adding polymorphic proof-of-cost `receipts()` relation and force-delete cleanup.
use App\Models\Concerns\HasReceipts;
// Base Eloquent Model class providing database persistence and attribute casting.
use Illuminate\Database\Eloquent\Model;
// Relationship types linking a Deployment to its Asset, approving User, and AssetReturn record.
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Represents a field deployment or borrowing assignment of a barangay Asset.
 *
 * Managed by `App\Http\Controllers\DeploymentController` (`deployment.*` routes) and `ReturnController`,
 * authorized via `App\Policies\DeploymentPolicy` (registered in `AppServiceProvider`), visualized in
 * `DashboardChartService`, `DashboardController`, `ReportController`, `NotificationService`,
 * archived via `ArchiveService`, and audited in `AuditLog::OPERATIONAL_AUDITABLE_TYPES`.
 */
class Deployment extends Model
{
    // Attach polymorphic Receipt support (`HasReceipts`) and soft-delete audit archiving (`Archivable`).
    use HasReceipts, \App\Traits\Archivable;

    /**
     * Mass-assignable columns populated by DeploymentController when dispatching or updating a deployment.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'asset_id',             // Foreign key referencing assets.id (the deployed Asset).
        'destination',          // Field site, purok, or evacuation center where the asset is deployed.
        'assigned_team',        // Responding barangay team or unit assigned to operate the asset.
        'borrower_type',        // Category of borrower (e.g., internal team, resident, external agency).
        'borrower_name',        // Full name of the individual/entity borrowing the equipment.
        'borrower_contact',     // Phone or contact details of the borrower.
        'borrower_address',     // Residential or office address of the borrower.
        'borrower_id_type',     // Presented identification card type for borrower verification.
        'borrower_id_number',   // Identification number recorded for accountability.
        'responsible_person',   // Designated custodian responsible for the asset while deployed.
        'deployment_date',      // Date the equipment was dispatched/issued.
        'expected_return_date', // Scheduled due date for returning the equipment (used by isOverdue()).
        'purpose',              // Operational reason or incident/event for the deployment.
        'condition_before',     // Asset physical condition snapshot prior to dispatch.
        'status',               // Lifecycle status ('active', 'pending_return', 'returned').
        'approved_by',          // Foreign key referencing users.id (officer who approved the deployment).
        'deleted_by',           // Foreign key referencing users.id (set automatically by Archivable on soft delete).
        'deletion_reason',      // Reason recorded when archiving this Deployment via Archivable.
    ];

    /**
     * Attribute type casts converting deployment/return dates and timestamps into Carbon instances.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'deployment_date'      => 'date',     // Cast dispatch date to Carbon date for trend queries and validation.
        'expected_return_date' => 'date',     // Cast due date to Carbon date so isOverdue() can call isPast().
        'created_at'           => 'datetime', // Cast creation timestamp to Carbon datetime.
        'updated_at'           => 'datetime', // Cast update timestamp to Carbon datetime.
    ];

    /**
     * Get the asset being deployed (inverse of `Asset::deployments()`).
     */
    public function asset(): BelongsTo
    {
        // Links deployments.asset_id to assets.id.
        return $this->belongsTo(Asset::class, 'asset_id');
    }

    /**
     * Approving officer user who authorized the deployment.
     */
    public function approvedByUser(): BelongsTo
    {
        // Links deployments.approved_by to users.id; eager-loaded in DeploymentController and AssetController.
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * User alias for approving officer (used in ReportController exports and views).
     */
    public function user(): BelongsTo
    {
        // Alias relationship mapping deployments.approved_by to users.id.
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Get the return record associated with this deployment (inverse of `AssetReturn::deployment()`).
     */
    public function returnRecord(): HasOne
    {
        // Links returns.deployment_id to deployments.id; checked by ArchiveService before force-deleting.
        return $this->hasOne(AssetReturn::class, 'deployment_id');
    }

    /**
     * Check if the deployment is returned.
     */
    public function isReturned(): bool
    {
        // True once ReturnController or DeploymentController::returnAsset() sets status to 'returned'.
        return $this->status === 'returned';
    }

    /**
     * Check if the deployment is overdue for return.
     */
    public function isOverdue(): bool
    {
        // Overdue when not yet returned, an expected_return_date exists, and that date is in the past.
        return $this->status !== 'returned'
            && $this->expected_return_date !== null
            && $this->expected_return_date->isPast();
    }
}
