<?php

// Declare the Eloquent model namespace for application domain entities.
namespace App\Models;

// Eloquent query builder type hint for role-based query scoping in scopeVisibleTo().
use Illuminate\Database\Eloquent\Builder;
// Base Eloquent Model class providing database persistence and JSON/datetime casting.
use Illuminate\Database\Eloquent\Model;
// Relationship types linking each log entry to its acting User and polymorphic auditable model.
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Immutable audit trail record capturing system, operational, archive, security, and financial events.
 *
 * Written primarily via `App\Services\AuditTrailService::log()` and queried with role-based visibility
 * controls (`scopeVisibleTo()`, `isVisibleTo()`) by `AssetHistoryController` (`asset-history.*` routes),
 * `DashboardController`, `ReportController` (`audit_trail`), `NotificationService`, and `ArchiveService`.
 */
class AuditLog extends Model
{
    // Disable Eloquent's automatic created_at/updated_at management; `created_at` is set explicitly on insert and logs are append-only.
    public $timestamps = false;

    /**
     * Equipment and field-operation entity types permitted for non-Admin roles
     * (Maintenance/Inventory Personnel and Barangay Staff).
     */
    public const OPERATIONAL_AUDITABLE_TYPES = [
        Asset::class,                       // Core barangay equipment registry items.
        Deployment::class,                  // Field deployment/borrowing records.
        AssetReturn::class,                 // Equipment return logs.
        Maintenance::class,                 // Corrective/preventive maintenance work orders.
        MaintenancePart::class,             // Parts consumed during maintenance.
        MaintenanceSchedule::class,         // Recurring preventive maintenance schedules.
        Inspection::class,                  // Physical safety/readiness inspection records.
        ReportedAsset::class,               // Damage/issue reports submitted for assets.
        ReportedAssetStatusHistory::class,  // Status progression entries on reported assets.
        Attachment::class,                  // Physical equipment components/attachments.
        Accessory::class,                   // Equipment accessories catalog items.
        AssetAccessory::class,              // Asset-paired accessory records.
        OperationalRequirement::class,      // Global operational consumables/requirements.
        OperationalRequirementRestock::class, // Restock entries for operational requirements.
        AssetNeed::class,                   // Asset-specific consumable/need entries.
        AssetDocument::class,               // Uploaded asset manuals, warranties, and certificates.
    ];

    /**
     * Administrative, archive/restore, security, role, and financial events
     * restricted exclusively to Administrators.
     */
    public const RESTRICTED_EVENTS = [
        'archived',             // Soft-deletion into Centralized Archived Records (Archivable trait).
        'restored',             // Restoration from Centralized Archived Records (Archivable trait / ArchiveService).
        'deleted',              // Record deletion event.
        'permanently_deleted',  // Permanent force-delete via ArchiveService.
        'force_deleted',        // Eloquent force-delete event.
        'document_deleted',     // Removal of an uploaded AssetDocument.
        'retired',              // Decommissioning/retirement of an Asset.
        'role_changed',         // User role reassignment.
        'permission_changed',   // User permission modification.
        'permissions_updated',  // Bulk user permissions update.
        'password_changed',     // Account password change.
        'password_reset',       // Admin-triggered or self password reset.
        'otp_verified',         // Phone OTP verification event.
        'login',                // User authentication login event.
        'logout',               // User logout event.
        'account_disabled',     // User account deactivation.
        'account_enabled',      // User account reactivation.
        'user_created',         // New user account provisioning.
        'user_updated',         // User account profile/admin update.
        'user_archived',        // User soft-deletion.
        'user_restored',        // User restoration from archive.
        'depreciation_updated', // Asset useful life / depreciation settings update.
        'salvage_updated',      // Asset salvage value update.
        'expense_recorded',     // Financial expense entry recorded.
        'financial_updated',    // General financial/valuation update.
    ];

    /**
     * Case-insensitive description markers identifying administrative, security,
     * archive/restore, or financial records that must remain Administrator-only.
     */
    public const RESTRICTED_DESCRIPTION_KEYWORDS = [
        'depreciation',              // Depreciation schedule or calculation remarks.
        'salvage',                   // Salvage value remarks.
        'useful life',               // Useful life lifespan updates.
        'book value',                // Net book value changes.
        'expense',                   // Expense ledger entries.
        'financial',                 // Financial configuration/reporting text.
        'user account',              // User provisioning/management text.
        'temporary password',        // Temporary credential issuance logs.
        'password reset',            // Password reset descriptions.
        'password changed',          // Password change descriptions.
        'otp',                       // One-time password verification text.
        'role and permission',       // Role & permission change text.
        'role changed',              // Role change descriptions.
        'permission',                // Permission-related log descriptions.
        'system configuration',      // System settings changes.
        'system administration',     // Admin-only system operations.
        'archived.',                 // Archivable default log phrase ("... archived.").
        'archived via',              // Archive action phrase.
        'archived or removed',       // AuditTrailService default delete phrase.
        'restored from archives',    // Archivable default restore phrase.
        'permanently deleted',       // ArchiveService permanent deletion phrase.
        'decommissioned and retired', // AuditTrailService asset retirement phrase.
    ];

    /**
     * Attribute keys restricted from non-Admin audit change diffs.
     */
    public const RESTRICTED_VALUE_KEYS = [
        'useful_life_years',   // Depreciation lifespan attribute on Asset.
        'salvage_value',       // Residual salvage value attribute on Asset.
        'salvage_notes',       // Salvage valuation remarks on Asset.
        'acquisition_cost',    // Asset purchase price.
        'unit_cost',           // Component/accessory unit cost.
        'total_cost',          // Aggregated cost field.
        'cost',                // Generic cost field (e.g., maintenance cost).
        'deleted_at',          // Soft-delete timestamp.
        'deleted_by',          // Archiving user ID.
        'deletion_reason',     // Archiving justification text.
        'role',                // User role identifier.
        'password',            // Hashed password attribute.
        'remember_token',      // Session remember token.
        'is_active',           // Account active/disabled flag.
        'must_change_password', // Forced password rotation flag.
        'phone_verified_at',   // Phone verification timestamp.
        'retirement_date',     // Asset retirement date.
        'retirement_reason',   // Asset retirement justification.
        'retired_by',          // User ID who retired the asset.
    ];

    /**
     * Mass-assignable columns written by AuditTrailService::log().
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'user_id',        // Foreign key referencing users.id (actor who triggered the action; nullable for system actions).
        'auditable_type', // Fully qualified Eloquent model class name (e.g., App\Models\Asset).
        'auditable_id',   // Primary key ID of the target Eloquent model instance.
        'event',          // Action slug (e.g., created, updated, status_changed, deployed, returned, archived).
        'description',    // Human-readable summary shown in Asset History, Dashboard, and Notifications.
        'old_values',     // JSON snapshot of previous attribute values before the change.
        'new_values',     // JSON snapshot of updated attribute values after the change.
        'ip_address',     // Client IP address captured from Request::ip().
        'user_agent',     // Truncated HTTP User-Agent string captured from Request::userAgent().
        'created_at',     // Explicit timestamp of when the audited action occurred.
    ];

    /**
     * Attribute type casts decoding JSON diffs into PHP arrays and parsing created_at.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'old_values' => 'array',    // Decode JSON column into associative array for diff inspection.
        'new_values' => 'array',    // Decode JSON column into associative array for diff inspection.
        'created_at' => 'datetime', // Cast timestamp to Carbon datetime for formatting and today() filtering.
    ];

    /**
     * Scope query to audit records visible to the given user role.
     * - Administrators retain access to the complete audit history.
     * - Maintenance/Inventory Personnel and Barangay Staff view permitted equipment operational activities only.
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        // Unauthenticated/null users must receive an empty result set.
        if (!$user) {
            return $query->whereRaw('1 = 0');
        }

        // Administrators (including Barangay Captain via User::isAdmin()) see unrestricted audit logs.
        if ($user->isAdmin()) {
            return $query;
        }

        // For non-admin roles, restrict to operational models, exclude restricted events/keywords, and hide valuation-only updates.
        $query->whereIn('auditable_type', self::OPERATIONAL_AUDITABLE_TYPES)
              ->whereNotIn('event', self::RESTRICTED_EVENTS)
              ->where(function (Builder $q) {
                  // Allow null descriptions or descriptions containing none of the restricted keywords.
                  $q->whereNull('description')
                    ->orWhere(function (Builder $dq) {
                        foreach (self::RESTRICTED_DESCRIPTION_KEYWORDS as $keyword) {
                            $dq->whereRaw('LOWER(description) NOT LIKE ?', ['%' . strtolower($keyword) . '%']);
                        }
                    });
              })
              ->where(function (Builder $jq) {
                  // Exclude 'updated' logs whose new_values JSON references depreciation/salvage columns.
                  $jq->where('event', '!=', 'updated')
                     ->orWhereNull('new_values')
                     ->orWhere(function (Builder $nq) {
                         $nq->where('new_values', 'not like', '%"useful_life_years"%')
                            ->where('new_values', 'not like', '%"salvage_value"%')
                            ->where('new_values', 'not like', '%"salvage_notes"%');
                     });
              });

        return $query;
    }

    /**
     * Determine whether this audit record is visible to the given user (frontend/collection guard).
     */
    public function isVisibleTo(?User $user): bool
    {
        // Deny visibility when no user context is provided.
        if (!$user) {
            return false;
        }

        // Administrators can view every audit log entry.
        if ($user->isAdmin()) {
            return true;
        }

        // Reject logs targeting non-operational models (e.g., User, Location, AssetCategory).
        if (!in_array($this->auditable_type, self::OPERATIONAL_AUDITABLE_TYPES, true)) {
            return false;
        }

        // Normalize event name and reject restricted security/admin/financial events.
        $event = strtolower((string) $this->event);
        if (in_array($event, self::RESTRICTED_EVENTS, true)) {
            return false;
        }

        // Reject logs whose description mentions any restricted administrative/financial keyword.
        $desc = strtolower((string) ($this->description ?? ''));
        if ($desc !== '') {
            foreach (self::RESTRICTED_DESCRIPTION_KEYWORDS as $keyword) {
                if (str_contains($desc, strtolower($keyword))) {
                    return false;
                }
            }
        }

        // Hide pure financial/admin field updates on operational models (e.g., lifespan/salvage updates on Asset)
        if ($event === 'updated') {
            // Collect all non-timestamp attribute keys present in either old_values or new_values.
            $changedKeys = array_values(array_diff(
                array_unique(array_merge(
                    array_keys(is_array($this->old_values) ? $this->old_values : []),
                    array_keys(is_array($this->new_values) ? $this->new_values : [])
                )),
                ['id', 'created_at', 'updated_at']
            ));

            // If at least one field changed and every changed field is in RESTRICTED_VALUE_KEYS, hide from non-admins.
            if (!empty($changedKeys) && empty(array_diff($changedKeys, self::RESTRICTED_VALUE_KEYS))) {
                return false;
            }
        }

        // Passed all visibility filters for non-admin users.
        return true;
    }

    /**
     * User who performed the action.
     */
    public function user(): BelongsTo
    {
        // Links audit_logs.user_id to users.id; checked by ArchiveService before permanently deleting a User.
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Polymorphic target entity (Asset, Deployment, Inspection, User, etc.).
     */
    public function auditable(): MorphTo
    {
        // Resolves auditable_type + auditable_id dynamically to the target Eloquent model.
        return $this->morphTo();
    }
}

