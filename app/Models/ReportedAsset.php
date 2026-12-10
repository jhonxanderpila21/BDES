<?php

// Declare the Eloquent model namespace under App\Models.
namespace App\Models;

// Trait enabling polymorphic `receipts()` attachments for supporting photos/evidence or repair receipts.
use App\Models\Concerns\HasReceipts;
// Workflow service defining valid statuses, types, open statuses, and transition rules for reported assets.
use App\Services\ReportedAssetService;
// Carbon date helper used to automatically populate `resolved_date` when a report reaches Done/Closed.
use Carbon\Carbon;
// Base Eloquent Model class providing ORM persistence and dirty-attribute tracking.
use Illuminate\Database\Eloquent\Model;
// Eloquent relationship type for single-parent foreign keys (asset, reporter, confirming user).
use Illuminate\Database\Eloquent\Relations\BelongsTo;
// Eloquent relationship type for pivot-table personnel assignments.
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
// Eloquent relationship type for one-to-many status audit history entries.
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Eloquent model representing an asset incident/issue report (`reported_assets` table) such as damage,
 * missing equipment, or malfunction.
 *
 * Managed by `ReportedAssetController` (`routes/web.php` `reported-assets.*`), surfaced in
 * `resources/views/asset-operations/reported-assets/index.blade.php`, and monitored by `NotificationService`.
 */
class ReportedAsset extends Model
{
    // Attach polymorphic receipts/evidence (`HasReceipts`) and soft-delete archiving with audit trail (`Archivable`).
    use HasReceipts, \App\Traits\Archivable;

    // Columns permitted for mass assignment via StoreReportedAssetRequest / UpdateReportedAssetRequest.
    protected $fillable = [
        // Foreign key (`assets.id`) of the asset being reported.
        'asset_id',
        // Denormalized category name auto-synced from the linked `Asset` on save for fast filtering/search.
        'asset_category',
        // Denormalized `"CODE — Name"` label auto-synced from the linked `Asset` on save.
        'asset_name',
        // Foreign key (`users.id`) of the user who submitted the incident report.
        'reported_by',
        // Issue classification ('Damage', 'Missing', 'Malfunction', 'Maintenance', 'Replacement', 'Other').
        'reported_type',
        // Current workflow status ('Pending', 'For Review', 'Ongoing', 'Done') governed by `ReportedAssetService`.
        'status',
        // Timestamp when an authorized officer confirmed receipt/review of the report via `reported-assets.confirm`.
        'confirmed_at',
        // Foreign key (`users.id`) of the officer who confirmed the report.
        'confirmed_by',
        // Location name where the incident/asset was observed.
        'location',
        // Detailed description of the damage, issue, or incident.
        'description',
        // Recommended or taken corrective action for the reported issue.
        'action',
        // Date the incident was reported.
        'reported_date',
        // Date the report was resolved; auto-populated in `booted()` when status transitions to Done/Closed.
        'resolved_date',
        // Foreign key (`users.id`) populated by `Archivable` when the report is soft-deleted.
        'deleted_by',
        // Archive reason populated by `Archivable` during soft deletion.
        'deletion_reason',
    ];

    // Attribute casts for Carbon dates/timestamps.
    protected $casts = [
        // Cast `reported_date` to a Carbon date instance.
        'reported_date' => 'date',
        // Cast `resolved_date` to a Carbon date instance.
        'resolved_date' => 'date',
        // Cast `confirmed_at` to a Carbon datetime instance.
        'confirmed_at'  => 'datetime',
        // Cast creation timestamp to Carbon.
        'created_at'    => 'datetime',
        // Cast update timestamp to Carbon.
        'updated_at'    => 'datetime',
    ];

    /**
     * Boot the model.
     */
    protected static function booted(): void
    {
        // Hook into Eloquent `saving` event to maintain denormalized asset labels and automatic resolution dates.
        static::saving(function (ReportedAsset $report) {
            // Auto-sync denormalized asset fields when asset_id changes
            if ($report->isDirty('asset_id') && $report->asset_id) {
                // Fetch the referenced Asset along with its Category to format display strings.
                $asset = Asset::with('category')->find($report->asset_id);
                // Populate `asset_name` and `asset_category` if the asset exists.
                if ($asset) {
                    // Store combined code and name with an em-dash for table display and keyword search.
                    $report->asset_name = $asset->code . ' — ' . $asset->name;
                    // Fall back to 'Unknown' if the asset has no associated category.
                    $report->asset_category = $asset->category->name ?? 'Unknown';
                }
            }

            // Auto-set resolved_date when status transitions to Done or Closed
            if ($report->isDirty('status') && in_array($report->status, [
                ReportedAssetService::STATUS_DONE,
                ReportedAssetService::STATUS_CLOSED,
            ]) && !$report->resolved_date) {
                // Default `resolved_date` to today if the caller did not supply one explicitly.
                $report->resolved_date = Carbon::today();
            }
        });
    }

    // ─── Relationships ───

    /**
     * Get the asset this report is about.
     */
    public function asset(): BelongsTo
    {
        // Link `reported_assets.asset_id` to `Asset`.
        return $this->belongsTo(Asset::class, 'asset_id');
    }

    /**
     * Get the user who filed this report.
     */
    public function reporter(): BelongsTo
    {
        // Link `reported_assets.reported_by` to the reporting `User`.
        return $this->belongsTo(User::class, 'reported_by');
    }

    /**
     * Get the status history entries for this report.
     */
    public function statusHistories(): HasMany
    {
        // One-to-many relationship to `ReportedAssetStatusHistory` timeline entries (`reported_asset_id`).
        return $this->hasMany(ReportedAssetStatusHistory::class, 'reported_asset_id');
    }

    /**
     * Get the personnel assigned to work on this report.
     */
    public function assignedPersonnel(): BelongsToMany
    {
        // Many-to-many relationship via `reported_asset_user` pivot table, updated in `ReportedAssetController::assignPersonnel()`.
        return $this->belongsToMany(User::class, 'reported_asset_user', 'reported_asset_id', 'user_id')->withTimestamps();
    }

    /**
     * Get the user who confirmed this report.
     */
    public function confirmedByUser(): BelongsTo
    {
        // Link `reported_assets.confirmed_by` to the confirming `User`.
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /**
     * Check if the report has been confirmed.
     */
    public function isConfirmed(): bool
    {
        // Return true once `confirmed_at` has been stamped.
        return !is_null($this->confirmed_at);
    }

    // ─── Status Transition ───

    /**
     * Attempt to change the report's status through the governed workflow.
     *
     * @return bool True if the transition was applied, false if it was invalid.
     */
    public function changeStatus(string $newStatus, ?int $userId = null, ?string $notes = null): bool
    {
        // Capture the existing status before applying the transition for validation and history logging.
        $currentStatus = $this->status;

        // Reject transitions not allowed by `ReportedAssetService::VALID_TRANSITIONS`.
        if (!ReportedAssetService::isValidTransition($currentStatus, $newStatus)) {
            return false;
        }

        // Update the status and save (triggers `booted()` saving hook to set `resolved_date` if Done/Closed).
        $this->status = $newStatus;
        $this->save();

        // Log the transition
        // Create an immutable audit row in `reported_asset_status_histories` for the show timeline.
        $this->statusHistories()->create([
            // Status prior to the change.
            'from_status' => $currentStatus,
            // New target status.
            'to_status'   => $newStatus,
            // ID of the user who triggered the status change.
            'changed_by'  => $userId,
            // Optional remarks explaining the transition.
            'notes'       => $notes,
        ]);

        // Signal to the controller (`ReportedAssetController::changeStatus()`) that the transition succeeded.
        return true;
    }

    /**
     * Check if this report is in an "open" (active/unresolved) state.
     */
    public function isOpen(): bool
    {
        // Check strictly whether `status` is one of Pending, For Review, or Ongoing.
        return in_array($this->status, ReportedAssetService::openStatuses(), true);
    }
}
