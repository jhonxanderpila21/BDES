<?php

// Declare the Eloquent model namespace under App\Models.
namespace App\Models;

// Base Eloquent Model class providing ORM persistence and timestamps.
use Illuminate\Database\Eloquent\Model;
// Eloquent relationship type linking each status history entry to its parent ReportedAsset and acting User.
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Eloquent model representing an audit trail entry for status transitions on a `ReportedAsset`
 * (`reported_asset_status_histories` table).
 *
 * Records are created automatically by `ReportedAsset::changeStatus()` and eager-loaded by
 * `ReportedAssetController::show()` (`statusHistories.changedByUser`) for the incident timeline UI.
 */
class ReportedAssetStatusHistory extends Model
{
    // Columns permitted for mass assignment when logging a status transition.
    protected $fillable = [
        // Foreign key (`reported_assets.id`) of the report whose status changed.
        'reported_asset_id',
        // Previous workflow status before the transition (e.g. 'Pending', 'For Review').
        'from_status',
        // New workflow status after the transition (e.g. 'Ongoing', 'Done').
        'to_status',
        // Foreign key (`users.id`) of the user who performed the status update.
        'changed_by',
        // Optional transition notes or resolution remarks.
        'notes',
    ];

    // Attribute casts ensuring timestamps serialize as Carbon instances.
    protected $casts = [
        // Cast creation timestamp (when the status transition occurred) to Carbon.
        'created_at' => 'datetime',
        // Cast update timestamp to Carbon.
        'updated_at' => 'datetime',
    ];

    /**
     * Get the reported asset this history entry belongs to.
     */
    public function reportedAsset(): BelongsTo
    {
        // Inverse one-to-many relationship back to `ReportedAsset`.
        return $this->belongsTo(ReportedAsset::class, 'reported_asset_id');
    }

    /**
     * Get the user who made this status change.
     */
    public function changedByUser(): BelongsTo
    {
        // Link `changed_by` to the `User` who triggered the transition.
        return $this->belongsTo(User::class, 'changed_by');
    }
}
