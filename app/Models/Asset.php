<?php
// Core Eloquent model representing a Barangay Disaster Equipment System (BDES) asset.
// Central hub connected to AssetController, DashboardController, AssetDepreciationController, AssetSalvageController, and financial/operational modules.

namespace App\Models;

// Base Eloquent Model class.
use Illuminate\Database\Eloquent\Model;
// Relation return type hints for parent lookups, child records, and polymorphic audit logs.
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Represents a tracked equipment Asset, including its taxonomy, lifecycle statuses, relationships, and COA depreciation/salvage accessors.
 */
class Asset extends Model
{
    // HasReceipts provides polymorphic receipts() & hard-delete cleanup; Archivable provides SoftDeletes, deletedByUser(), and archive/restore AuditTrailService logs.
    use \App\Models\Concerns\HasReceipts, \App\Traits\Archivable;

    // Columns allowed for mass assignment via AssetController and valuation controllers.
    protected $fillable = [
        'code',              // Unique asset identifier/property tag (e.g., BDES-001)
        'name',              // Equipment name/title
        'category_id',       // Foreign key referencing asset_categories.id (AssetCategory)
        'type_id',           // Foreign key referencing asset_types.id (AssetType)
        'serial_number',     // Manufacturer serial number
        'manufacturer',      // Brand or equipment maker
        'purchase_date',     // Acquisition date used to compute asset age in years
        'acquisition_cost',  // Purchase price used for COA PPE vs. Semi-Expendable classification
        'useful_life_years', // Expected service lifespan in years (falls back to 5 when unset/zero)
        'salvage_value',     // Optional custom residual/salvage value managed in AssetSalvageController
        'salvage_notes',     // Justification or notes for custom salvage valuation
        'warranty_expiry',   // Manufacturer warranty expiration date
        'location_id',       // Foreign key referencing locations.id (current storage/deployment Location)
        'condition',         // Physical condition state (e.g., good, fair, poor)
        'status',            // Operational lifecycle status (available, deployed, under_maintenance, out_of_service, lost, retired)
        'notes',             // General remarks or specifications
        'retirement_date',   // Date the asset was retired via AssetController::retire
        'retirement_reason', // Recorded justification for retiring the asset
        'retired_by',        // Foreign key referencing users.id of the authorizing user
        'deleted_by',        // Foreign key referencing users.id set automatically by Archivable on soft delete
        'deletion_reason',   // Archival reason set automatically by Archivable on soft delete
    ];

    // Automatic attribute casting between database values and PHP/Carbon types.
    protected $casts = [
        'purchase_date'      => 'date',      // Cast to Carbon date instance
        'acquisition_cost'   => 'decimal:2', // Format currency to 2 decimal places
        'useful_life_years'  => 'integer',   // Cast lifespan to integer
        'salvage_value'      => 'decimal:2', // Format currency to 2 decimal places
        'warranty_expiry'    => 'date',      // Cast to Carbon date instance
        'retirement_date'    => 'date',      // Cast to Carbon date instance
        'created_at'         => 'datetime',  // Cast creation timestamp to Carbon
        'updated_at'         => 'datetime',  // Cast update timestamp to Carbon
    ];

    /**
     * Get the category this asset belongs to (App\Models\AssetCategory via category_id).
     */
    public function category(): BelongsTo
    {
        // Inverse one-to-many relation to AssetCategory.
        return $this->belongsTo(AssetCategory::class, 'category_id');
    }

    /**
     * Get the type of this asset (App\Models\AssetType via type_id).
     */
    public function type(): BelongsTo
    {
        // Inverse one-to-many relation to AssetType.
        return $this->belongsTo(AssetType::class, 'type_id');
    }

    /**
     * Get the location of this asset (App\Models\Location via location_id).
     */
    public function location(): BelongsTo
    {
        // Inverse one-to-many relation to Location.
        return $this->belongsTo(Location::class, 'location_id');
    }

    /**
     * Get user who authorized the retirement (App\Models\User via retired_by).
     */
    public function retiredBy(): BelongsTo
    {
        // Inverse relation pointing to the User who performed AssetController::retire.
        return $this->belongsTo(User::class, 'retired_by');
    }

    /**
     * Get all attachments for this asset (App\Models\Attachment via asset_id).
     */
    public function attachments(): HasMany
    {
        // One-to-many relation to physical equipment Attachment records.
        return $this->hasMany(Attachment::class, 'asset_id');
    }

    /**
     * Get all digital documents for this asset (App\Models\AssetDocument via asset_id).
     */
    public function documents(): HasMany
    {
        // One-to-many relation to uploaded AssetDocument files managed by AssetDocumentController.
        return $this->hasMany(AssetDocument::class, 'asset_id');
    }

    /**
     * Get all deployments of this asset (App\Models\Deployment via asset_id).
     */
    public function deployments(): HasMany
    {
        // One-to-many relation to Deployment assignments managed by DeploymentController.
        return $this->hasMany(Deployment::class, 'asset_id');
    }

    /**
     * Get all return records of this asset (App\Models\AssetReturn via asset_id).
     */
    public function returns(): HasMany
    {
        // One-to-many relation to AssetReturn logs managed by ReturnController.
        return $this->hasMany(AssetReturn::class, 'asset_id');
    }

    /**
     * Get all maintenance records for this asset (App\Models\Maintenance via asset_id).
     */
    public function maintenance(): HasMany
    {
        // One-to-many relation to Maintenance work orders managed by MaintenanceController.
        return $this->hasMany(Maintenance::class, 'asset_id');
    }

    /**
     * Get all inspection records for this asset (App\Models\Inspection via asset_id).
     */
    public function inspections(): HasMany
    {
        // One-to-many relation to Inspection records managed by InspectionController.
        return $this->hasMany(Inspection::class, 'asset_id');
    }

    /**
     * Get all asset need entries for this asset (App\Models\AssetNeed via asset_id).
     */
    public function assetNeeds(): HasMany
    {
        // One-to-many relation to AssetNeed replenishment items managed by AssetNeedController.
        return $this->hasMany(AssetNeed::class, 'asset_id');
    }

    /**
     * Get all preventive maintenance schedules for this asset (App\Models\MaintenanceSchedule via asset_id).
     */
    public function maintenanceSchedules(): HasMany
    {
        // One-to-many relation to recurring MaintenanceSchedule entries managed by MaintenanceScheduleController.
        return $this->hasMany(MaintenanceSchedule::class, 'asset_id');
    }

    /**
     * Get all accessories for this asset (App\Models\AssetAccessory via asset_id).
     */
    public function accessories(): HasMany
    {
        // One-to-many relation to per-asset AssetAccessory records managed by AssetAccessoryController.
        return $this->hasMany(AssetAccessory::class, 'asset_id');
    }

    /**
     * Get all reported asset entries for this asset (App\Models\ReportedAsset via asset_id).
     */
    public function reportedAssets(): HasMany
    {
        // One-to-many relation to incident/damage ReportedAsset records managed by ReportedAssetController.
        return $this->hasMany(ReportedAsset::class, 'asset_id');
    }

    /**
     * Get all audit trail events for this asset (polymorphic App\Models\AuditLog ordered newest first).
     */
    public function auditLogs(): MorphMany
    {
        // Polymorphic relation matching auditable_type/auditable_id in AuditLog, sorted newest first.
        return $this->morphMany(AuditLog::class, 'auditable')->orderByDesc('created_at');
    }

    /**
     * Scope for active (non-retired) assets (`Asset::active()`).
     */
    public function scopeActive($query)
    {
        // Exclude permanently retired equipment from active operational queries.
        return $query->where('status', '!=', 'retired');
    }

    /**
     * Scope for assets ready for deployment (`Asset::available()`).
     */
    public function scopeAvailable($query)
    {
        // Filter assets whose status column is 'available'.
        return $query->where('status', 'available');
    }

    /**
     * Scope for currently deployed assets (`Asset::deployed()`).
     */
    public function scopeDeployed($query)
    {
        // Filter assets whose status column is 'deployed'.
        return $query->where('status', 'deployed');
    }

    /**
     * Scope for assets currently undergoing repair/maintenance (`Asset::underMaintenance()`).
     */
    public function scopeUnderMaintenance($query)
    {
        // Filter assets whose status column is 'under_maintenance'.
        return $query->where('status', 'under_maintenance');
    }

    /**
     * Scope for out-of-service assets (`Asset::outOfService()`).
     */
    public function scopeOutOfService($query)
    {
        // Filter assets whose status column is 'out_of_service'.
        return $query->where('status', 'out_of_service');
    }

    /**
     * Scope for lost/missing assets (`Asset::lost()`).
     */
    public function scopeLost($query)
    {
        // Filter assets whose status column is 'lost'.
        return $query->where('status', 'lost');
    }

    /**
     * Scope for retired assets (`Asset::retired()`).
     */
    public function scopeRetired($query)
    {
        // Filter assets whose status column is 'retired'.
        return $query->where('status', 'retired');
    }

    /**
     * Check if this asset has any open (unresolved) reports (`$asset->has_open_report`).
     */
    public function getHasOpenReportAttribute(): bool
    {
        // Query related ReportedAsset rows matching active/open statuses defined in ReportedAssetService::openStatuses().
        return $this->reportedAssets()
            ->whereIn('status', \App\Services\ReportedAssetService::openStatuses())
            ->exists();
    }

    /**
     * Financial & Valuation Accessors (Philippine Government Standard: COA Circular No. 2022-004 & GAM for LGUs)
     */

    /**
     * Determine whether acquisition_cost meets the ₱50,000+ Capitalized PPE threshold (`$asset->is_capitalized_ppe`).
     */
    public function getIsCapitalizedPpeAttribute(): bool
    {
        // Delegate threshold check (>= 50000.00) to PhilippineAccountingStandardService.
        return \App\Services\PhilippineAccountingStandardService::isCapitalizedPpe(
            $this->acquisition_cost !== null ? (float) $this->acquisition_cost : null
        );
    }

    /**
     * Determine whether acquisition_cost falls under Semi-Expendable Property (< ₱50,000) (`$asset->is_semi_expendable`).
     */
    public function getIsSemiExpendableAttribute(): bool
    {
        // Delegate semi-expendable check (> 0 and < 50000.00) to PhilippineAccountingStandardService.
        return \App\Services\PhilippineAccountingStandardService::isSemiExpendable(
            $this->acquisition_cost !== null ? (float) $this->acquisition_cost : null
        );
    }

    /**
     * Get the human-readable COA statutory classification label (`$asset->coa_classification`).
     */
    public function getCoaClassificationAttribute(): string
    {
        // Return 'Capitalized PPE (₱50,000+)', 'Semi-Expendable Property (< ₱50,000)', or 'Unclassified / Zero Cost'.
        return \App\Services\PhilippineAccountingStandardService::getClassification(
            $this->acquisition_cost !== null ? (float) $this->acquisition_cost : null
        );
    }

    /**
     * Get the asset's effective useful life in years (`$asset->effective_useful_life`), defaulting to 5 years.
     */
    public function getEffectiveUsefulLifeAttribute(): int
    {
        // Use configured useful_life_years when positive; otherwise fall back to 5-year standard default.
        return $this->useful_life_years > 0 ? $this->useful_life_years : 5;
    }

    /**
     * Compute statutory or custom salvage value (`$asset->calculated_salvage_value`).
     */
    public function getCalculatedSalvageValueAttribute(): float
    {
        // Enforce Philippine Statutory Limit: Items below ₱50,000 (Semi-Expendable) cannot have salvage value
        if (!$this->is_capitalized_ppe) {
            return 0.0;
        }

        // Return explicitly overridden salvage_value if set and greater than zero.
        if ($this->salvage_value !== null && $this->salvage_value > 0) {
            return (float) $this->salvage_value;
        }

        // Philippine COA standard default: residual rate percentage (DEFAULT_RESIDUAL_RATE in PhilippineAccountingStandardService) of acquisition cost
        $cost = (float) ($this->acquisition_cost ?? 0);
        return round($cost * \App\Services\PhilippineAccountingStandardService::DEFAULT_RESIDUAL_RATE, 2);
    }

    /**
     * Compute the fixed statutory residual floor used for straight-line depreciation (`$asset->depreciation_residual_value`).
     */
    public function getDepreciationResidualValueAttribute(): float
    {
        // Non-capitalized (semi-expendable) items are non-depreciable and have zero residual value.
        if (!$this->is_capitalized_ppe) {
            return 0.0;
        }

        // Multiply acquisition cost by DEPRECIATION_RESIDUAL_RATE and round to 2 decimal places.
        $cost = (float) ($this->acquisition_cost ?? 0);
        return round($cost * \App\Services\PhilippineAccountingStandardService::DEPRECIATION_RESIDUAL_RATE, 2);
    }

    /**
     * Compute the total depreciable amount over the asset's useful life (`$asset->depreciable_amount`).
     */
    public function getDepreciableAmountAttribute(): float
    {
        // Items below ₱50,000 cannot be depreciated under COA standard
        if (!$this->is_capitalized_ppe) {
            return 0.0;
        }

        // Subtract residual value from acquisition cost, floored at 0.0.
        $cost = (float) ($this->acquisition_cost ?? 0);
        return max(0.0, round($cost - $this->depreciation_residual_value, 2));
    }

    /**
     * Compute annual straight-line depreciation expense (`$asset->annual_depreciation`).
     */
    public function getAnnualDepreciationAttribute(): float
    {
        // Semi-expendable items do not depreciate.
        if (!$this->is_capitalized_ppe) {
            return 0.0;
        }

        // Divide depreciable amount evenly across effective useful life years.
        $life = $this->effective_useful_life;
        return $life > 0 ? round($this->depreciable_amount / $life, 2) : 0.0;
    }

    /**
     * Compute monthly straight-line depreciation expense (`$asset->monthly_depreciation`).
     */
    public function getMonthlyDepreciationAttribute(): float
    {
        // Semi-expendable items do not depreciate.
        if (!$this->is_capitalized_ppe) {
            return 0.0;
        }

        // Divide depreciable amount across total months (effective_useful_life * 12).
        $life = $this->effective_useful_life;
        return $life > 0 ? round($this->depreciable_amount / ($life * 12), 2) : 0.0;
    }

    /**
     * Compute elapsed asset age in fractional years since purchase_date (`$asset->age_in_years`).
     */
    public function getAgeInYearsAttribute(): float
    {
        // Return 0.0 when no purchase_date is recorded.
        if (!$this->purchase_date) {
            return 0.0;
        }

        // Calculate absolute day-normalized difference in fractional years between purchase_date and today.
        $years = abs(\Carbon\Carbon::parse($this->purchase_date)->startOfDay()->floatDiffInYears(now()->startOfDay()));
        return max(0.0, round($years, 2));
    }

    /**
     * Compute total accumulated depreciation to date, capped at depreciable_amount (`$asset->accumulated_depreciation`).
     */
    public function getAccumulatedDepreciationAttribute(): float
    {
        // Semi-expendable items carry zero accumulated depreciation.
        if (!$this->is_capitalized_ppe) {
            return 0.0;
        }

        // Cap elapsed age at useful life so depreciation stops once fully depreciated.
        $cappedAge = min((float) $this->effective_useful_life, $this->age_in_years);
        $accum = $cappedAge * $this->annual_depreciation;
        // Ensure rounding never exceeds total depreciable_amount.
        return min($this->depreciable_amount, round($accum, 2));
    }

    /**
     * Compute current net book value (`$asset->current_book_value`), floored at residual value.
     */
    public function getCurrentBookValueAttribute(): float
    {
        $cost = (float) ($this->acquisition_cost ?? 0);

        // Semi-expendable items retain their recorded cost as book value (no depreciation deducted).
        if (!$this->is_capitalized_ppe) {
            return $cost;
        }

        // Subtract accumulated depreciation from acquisition cost without dropping below depreciation_residual_value.
        $val = $cost - $this->accumulated_depreciation;
        return max($this->depreciation_residual_value, round($val, 2));
    }

    /**
     * Compute depreciation progress as a 0–100 percentage of acquisition cost (`$asset->depreciation_percentage`).
     */
    public function getDepreciationPercentageAttribute(): float
    {
        // Semi-expendable items report 0% depreciation.
        if (!$this->is_capitalized_ppe) {
            return 0.0;
        }

        $cost = (float) ($this->acquisition_cost ?? 0);
        // Guard against division by zero when cost is missing or non-positive.
        if ($cost <= 0) {
            return 0.0;
        }
        // Express accumulated depreciation as a percentage of acquisition cost, capped at 100.0%.
        return min(100.0, round(($this->accumulated_depreciation / $cost) * 100, 1));
    }
}
