<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class AuditLog extends Model
{
    public $timestamps = false;

    /**
     * Equipment and field-operation entity types permitted for non-Admin roles
     * (Maintenance/Inventory Personnel and Barangay Staff).
     */
    public const OPERATIONAL_AUDITABLE_TYPES = [
        Asset::class,
        Deployment::class,
        AssetReturn::class,
        Maintenance::class,
        MaintenancePart::class,
        MaintenanceSchedule::class,
        Inspection::class,
        ReportedAsset::class,
        ReportedAssetStatusHistory::class,
        Attachment::class,
        Accessory::class,
        AssetAccessory::class,
        OperationalRequirement::class,
        OperationalRequirementRestock::class,
        AssetNeed::class,
        AssetDocument::class,
    ];

    /**
     * Administrative, archive/restore, security, role, and financial events
     * restricted exclusively to Administrators.
     */
    public const RESTRICTED_EVENTS = [
        'archived',
        'restored',
        'deleted',
        'permanently_deleted',
        'force_deleted',
        'document_deleted',
        'retired',
        'role_changed',
        'permission_changed',
        'permissions_updated',
        'password_changed',
        'password_reset',
        'otp_verified',
        'login',
        'logout',
        'account_disabled',
        'account_enabled',
        'user_created',
        'user_updated',
        'user_archived',
        'user_restored',
        'depreciation_updated',
        'salvage_updated',
        'expense_recorded',
        'financial_updated',
    ];

    /**
     * Case-insensitive description markers identifying administrative, security,
     * archive/restore, or financial records that must remain Administrator-only.
     */
    public const RESTRICTED_DESCRIPTION_KEYWORDS = [
        'depreciation',
        'salvage',
        'useful life',
        'book value',
        'expense',
        'financial',
        'user account',
        'temporary password',
        'password reset',
        'password changed',
        'otp',
        'role and permission',
        'role changed',
        'permission',
        'system configuration',
        'system administration',
        'archived.',
        'archived via',
        'archived or removed',
        'restored from archives',
        'permanently deleted',
        'decommissioned and retired',
    ];

    /**
     * Attribute keys restricted from non-Admin audit change diffs.
     */
    public const RESTRICTED_VALUE_KEYS = [
        'useful_life_years',
        'salvage_value',
        'salvage_notes',
        'acquisition_cost',
        'unit_cost',
        'total_cost',
        'cost',
        'deleted_at',
        'deleted_by',
        'deletion_reason',
        'role',
        'password',
        'remember_token',
        'is_active',
        'must_change_password',
        'phone_verified_at',
        'retirement_date',
        'retirement_reason',
        'retired_by',
    ];

    protected $fillable = [
        'user_id',
        'auditable_type',
        'auditable_id',
        'event',
        'description',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
        'created_at',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'created_at' => 'datetime',
    ];

    /**
     * Scope query to audit records visible to the given user role.
     * - Administrators retain access to the complete audit history.
     * - Maintenance/Inventory Personnel and Barangay Staff view permitted equipment operational activities only.
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if (!$user) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->isAdmin()) {
            return $query;
        }

        // Inventory & Maintenance users only view audit records they performed themselves
        if (!$user->isViewer() && !$user->hasRole('viewer', 'staff')) {
            $query->where('user_id', $user->id);
        }

        $query->whereIn('auditable_type', self::OPERATIONAL_AUDITABLE_TYPES)
              ->whereNotIn('event', self::RESTRICTED_EVENTS)
              ->where(function (Builder $q) {
                  $q->whereNull('description')
                    ->orWhere(function (Builder $dq) {
                        foreach (self::RESTRICTED_DESCRIPTION_KEYWORDS as $keyword) {
                            $dq->whereRaw('LOWER(description) NOT LIKE ?', ['%' . strtolower($keyword) . '%']);
                        }
                    });
              })
              ->where(function (Builder $jq) {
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
        if (!$user) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        if (!$user->isViewer() && !$user->hasRole('viewer', 'staff') && (int) $this->user_id !== (int) $user->id) {
            return false;
        }

        if (!in_array($this->auditable_type, self::OPERATIONAL_AUDITABLE_TYPES, true)) {
            return false;
        }

        $event = strtolower((string) $this->event);
        if (in_array($event, self::RESTRICTED_EVENTS, true)) {
            return false;
        }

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
            $changedKeys = array_values(array_diff(
                array_unique(array_merge(
                    array_keys(is_array($this->old_values) ? $this->old_values : []),
                    array_keys(is_array($this->new_values) ? $this->new_values : [])
                )),
                ['id', 'created_at', 'updated_at']
            ));

            if (!empty($changedKeys) && empty(array_diff($changedKeys, self::RESTRICTED_VALUE_KEYS))) {
                return false;
            }
        }

        return true;
    }

    /**
     * User who performed the action.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Polymorphic target entity.
     */
    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }
}

