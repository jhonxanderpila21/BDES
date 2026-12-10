<?php

// Declare the Eloquent model namespace for application domain entities.
namespace App\Models;

// Base Eloquent Model class providing table mapping, fillable protection, and casts.
use Illuminate\Database\Eloquent\Model;
// Eloquent BelongsTo relationship type linking a return record to Asset, User, and Deployment.
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Records the physical return of a deployed Asset back into barangay custody (`returns` table).
 *
 * Managed by `App\Http\Controllers\ReturnController` (`returns.*` routes) and `DeploymentController::returnAsset()`
 * (`deployment.return` route), referenced by `Deployment::returnRecord()`, `Asset::returns()`,
 * `ReportController` (`deployment_history` export/view), and `AuditLog::OPERATIONAL_AUDITABLE_TYPES`.
 */
class AssetReturn extends Model
{
    /**
     * Explicit database table name because Eloquent would otherwise infer `asset_returns`.
     *
     * @var string
     */
    protected $table = 'returns';

    /**
     * Mass-assignable attributes populated when recording an equipment return in ReturnController / DeploymentController.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'deployment_id',       // Foreign key referencing deployments.id (the Deployment being closed by this return).
        'asset_id',            // Foreign key referencing assets.id (the returned Asset whose status/condition is updated).
        'returned_by',         // Name of the borrower or personnel returning the equipment.
        'received_by',         // Foreign key referencing users.id (officer who verified and received the return).
        'return_date',         // Calendar date when the asset was physically returned.
        'condition',           // Post-return condition rating (excellent, good, fair, poor) driving Asset status updates.
        'damage_notes',        // Optional remarks detailing damage observed upon return.
        'missing_accessories', // Optional list/notes of accessories not returned with the asset.
        'actual_location',     // Physical storage/drop-off location recorded at return time.
        'status',              // Return intake status (received, damage_noted, incomplete_accessories).
    ];

    /**
     * Attribute type casts for return date and audit timestamps.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'return_date' => 'date',     // Cast to Carbon date instance for formatting and comparisons against deployment_date.
        'created_at'  => 'datetime', // Cast record creation timestamp to Carbon datetime.
        'updated_at'  => 'datetime', // Cast record update timestamp to Carbon datetime.
    ];

    /**
     * Get the asset that was returned (inverse of `Asset::returns()`).
     */
    public function asset(): BelongsTo
    {
        // Links returns.asset_id to assets.id.
        return $this->belongsTo(Asset::class, 'asset_id');
    }

    /**
     * Receiving officer user who accepted the returned equipment.
     */
    public function receivedByUser(): BelongsTo
    {
        // Links returns.received_by to users.id; eager-loaded in DeploymentController and ReportController.
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * Get the deployment associated with this return (inverse of `Deployment::returnRecord()`).
     */
    public function deployment(): BelongsTo
    {
        // Links returns.deployment_id to deployments.id.
        return $this->belongsTo(Deployment::class, 'deployment_id');
    }
}
