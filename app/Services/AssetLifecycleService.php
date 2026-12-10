<?php

// Declare the service namespace for asset lifecycle state machine operations.
namespace App\Services;

// Import Asset and User Eloquent models involved in lifecycle transitions and retirement metadata.
use App\Models\Asset;
use App\Models\User;
// Import DB facade to wrap status updates, child cleanups, and audit logs in atomic transactions.
use Illuminate\Support\Facades\DB;
// Import ValidationException so disallowed state transitions surface as standard Laravel validation errors.
use Illuminate\Validation\ValidationException;

/**
 * State-machine service governing Asset status transitions, retirement, loss reporting, and safe deletion.
 *
 * Used across AssetController, DeploymentController, MaintenanceController, and Blade asset views
 * (assets/index.blade.php, assets/show.blade.php) to enforce valid lifecycle transitions and log
 * every state change via AuditTrailService.
 */
class AssetLifecycleService
{
    /**
     * Valid lifecycle statuses.
     */
    // Asset is functional, in storage/station, and ready for deployment.
    public const STATUS_AVAILABLE         = 'available';
    // Asset is currently checked out / deployed to a field operation.
    public const STATUS_DEPLOYED          = 'deployed';
    // Asset is undergoing repair or servicing and cannot be deployed.
    public const STATUS_UNDER_MAINTENANCE = 'under_maintenance';
    // Asset is defective/unusable and awaiting repair, recertification, or retirement.
    public const STATUS_OUT_OF_SERVICE    = 'out_of_service';
    // Asset cannot be located or was lost during operations.
    public const STATUS_LOST              = 'lost';
    // Asset has been permanently decommissioned from active inventory.
    public const STATUS_RETIRED           = 'retired';

    /**
     * All recognized statuses.
     *
     * Maps internal status keys to human-readable labels for forms, badges, and error messages.
     */
    public static function statuses(): array
    {
        // Return associative array of status slug => display label.
        return [
            self::STATUS_AVAILABLE         => 'Available & Ready',
            self::STATUS_DEPLOYED          => 'Deployed in Field',
            self::STATUS_UNDER_MAINTENANCE => 'Under Maintenance',
            self::STATUS_OUT_OF_SERVICE    => 'Out of Service',
            self::STATUS_LOST              => 'Lost / Missing',
            self::STATUS_RETIRED           => 'Retired / Decommissioned',
        ];
    }

    /**
     * Allowed status transitions matrix.
     * key = fromStatus, value = array of allowed toStatuses.
     */
    protected static array $allowedTransitions = [
        // From available: asset may be deployed, serviced, marked defective, lost, or retired.
        self::STATUS_AVAILABLE => [
            self::STATUS_DEPLOYED,
            self::STATUS_UNDER_MAINTENANCE,
            self::STATUS_OUT_OF_SERVICE,
            self::STATUS_LOST,
            self::STATUS_RETIRED,
        ],
        // From deployed: must return to available/maintenance/out-of-service, or be flagged lost.
        self::STATUS_DEPLOYED => [
            self::STATUS_AVAILABLE,         // Normal return
            self::STATUS_UNDER_MAINTENANCE, // Returned with damage requiring repair
            self::STATUS_OUT_OF_SERVICE,    // Returned defective
            self::STATUS_LOST,              // Lost during field operation
        ],
        // From under_maintenance: can return to service, fail into out_of_service/retired, or be lost.
        self::STATUS_UNDER_MAINTENANCE => [
            self::STATUS_AVAILABLE,         // Repair completed successfully
            self::STATUS_OUT_OF_SERVICE,    // Deemed unrepairable
            self::STATUS_RETIRED,           // Beyond economic repair -> retired
            self::STATUS_LOST,
        ],
        // From out_of_service: can enter maintenance, be recertified as available, retired, or lost.
        self::STATUS_OUT_OF_SERVICE => [
            self::STATUS_UNDER_MAINTENANCE, // Sent for servicing/overhaul
            self::STATUS_AVAILABLE,         // Recertified/fixed
            self::STATUS_RETIRED,           // Formal decommissioning
            self::STATUS_LOST,
        ],
        // From lost: can be recovered (available or out_of_service) or formally written off (retired).
        self::STATUS_LOST => [
            self::STATUS_AVAILABLE,         // Found/recovered in good order
            self::STATUS_OUT_OF_SERVICE,    // Recovered damaged
            self::STATUS_RETIRED,           // Written off after investigation
        ],
        // From retired: terminal except exceptional reactivation to out_of_service for inspection.
        self::STATUS_RETIRED => [
            // Terminal state; exceptional reactivation requires explicit override
            self::STATUS_OUT_OF_SERVICE,
        ],
    ];

    /**
     * Check if a status transition is permitted.
     *
     * Used by controllers (AssetController, DeploymentController, MaintenanceController) before
     * invoking transition() so callers can branch or show user-friendly validation errors.
     */
    public static function canTransition(Asset $asset, string $newStatus): bool
    {
        // Idempotent no-op transitions to the current status are always allowed.
        if ($asset->status === $newStatus) {
            return true;
        }

        // Look up permitted target statuses for the asset's current status and verify membership.
        $allowed = static::$allowedTransitions[$asset->status] ?? [];
        return in_array($newStatus, $allowed, true);
    }

    /**
     * Perform a validated status transition with audit logging.
     *
     * Updates the Asset record inside a DB transaction, populates retirement fields when
     * transitioning to STATUS_RETIRED, and logs the change via AuditTrailService.
     *
     * @throws ValidationException
     */
    public static function transition(Asset $asset, string $newStatus, ?string $reason = null, ?User $user = null): Asset
    {
        // Reject invalid transitions by throwing a ValidationException tied to the 'status' field.
        if (!static::canTransition($asset, $newStatus)) {
            $fromLabel = static::statuses()[$asset->status] ?? $asset->status;
            $toLabel   = static::statuses()[$newStatus] ?? $newStatus;
            throw ValidationException::withMessages([
                'status' => "Invalid asset lifecycle transition: Cannot change status from [{$fromLabel}] to [{$toLabel}].",
            ]);
        }

        // Short-circuit if the asset is already in the requested status (no DB write or audit entry).
        if ($asset->status === $newStatus) {
            return $asset;
        }

        // Execute status update and audit trail creation atomically.
        return DB::transaction(function () use ($asset, $newStatus, $reason, $user) {
            // Capture prior status for audit diff tracking.
            $oldStatus = $asset->status;
            $oldValues = ['status' => $oldStatus];

            // Assign the new lifecycle status to the model.
            $asset->status = $newStatus;

            // Populate decommissioning metadata when transitioning to retired.
            if ($newStatus === self::STATUS_RETIRED) {
                $asset->retirement_date   = now()->toDateString();
                $asset->retirement_reason = $reason ?? 'Decommissioned by authorized personnel.';
                $asset->retired_by        = $user?->id ?? auth()->id();
            }

            // Persist the asset state change.
            $asset->save();

            // Build new-value snapshot for the audit log.
            $newValues = [
                'status'            => $newStatus,
                'retirement_date'   => $asset->retirement_date,
                'retirement_reason' => $asset->retirement_reason,
            ];

            // Compose human-readable audit description and append optional reason.
            $desc = "Lifecycle transition: changed from [{$oldStatus}] to [{$newStatus}]." . ($reason ? " Reason: {$reason}" : '');
            // Record the transition in the audit_logs table via AuditTrailService.
            AuditTrailService::log('status_changed', $asset, $desc, $oldValues, $newValues, $user?->id);

            // Return the updated Asset instance.
            return $asset;
        });
    }

    /**
     * Gracefully retire an asset.
     *
     * Blocks retiring currently deployed assets so field returns are completed first.
     */
    public static function retire(Asset $asset, string $reason, ?User $user = null): Asset
    {
        // Guard against retiring an asset that is still checked out in the field.
        if ($asset->status === self::STATUS_DEPLOYED) {
            throw ValidationException::withMessages([
                'status' => 'Cannot retire an asset that is currently deployed in the field. Please complete its return first.',
            ]);
        }

        // Delegate to transition() with STATUS_RETIRED.
        return static::transition($asset, self::STATUS_RETIRED, $reason, $user);
    }

    /**
     * Flag an asset as lost/missing.
     */
    public static function markLost(Asset $asset, string $reason, ?User $user = null): Asset
    {
        // Delegate to transition() with STATUS_LOST.
        return static::transition($asset, self::STATUS_LOST, $reason, $user);
    }

    /**
     * Handle safe deletion/retirement for assets with history.
     *
     * Called by AssetController::destroy(). Retires the asset instead of deleting it when
     * operational history exists; otherwise deletes it and its child attachments/accessories.
     */
    public static function safeDeleteOrRetire(Asset $asset, string $reason = 'Asset deleted via management interface.', ?User $user = null): bool
    {
        // Check whether the asset has any linked deployments, maintenance, inspections, or returns.
        $hasHistory = $asset->deployments()->exists()
            || $asset->maintenance()->exists()
            || $asset->inspections()->exists()
            || $asset->returns()->exists();

        // Preserve accountability by retiring instead of deleting when operational history exists.
        if ($hasHistory) {
            static::retire($asset, "Retired in lieu of deletion due to linked historical operational records: {$reason}", $user);
            return false; // Not hard-deleted; preserved as retired
        }

        // No operational history exists: remove child records and soft-delete/delete the asset atomically.
        DB::transaction(function () use ($asset, $user) {
            // Log deletion before deleting the record so model attributes remain intact.
            AuditTrailService::log('deleted', $asset, "Asset {$asset->code} permanently removed from system (no operational history).", $asset->toArray(), null, $user?->id);
            // Clean up child attachments and accessories associated with this asset.
            $asset->attachments()->delete();
            $asset->accessories()->delete();
            // Delete (or soft-delete via Archivable) the asset itself.
            $asset->delete();
        });

        // Return true to inform AssetController that deletion proceeded rather than retirement.
        return true;
    }
}
