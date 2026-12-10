<?php

// Declare the Eloquent model namespace for application domain entities.
namespace App\Models;

// Base Eloquent Model class providing persistence, attribute casts, and model events.
use Illuminate\Database\Eloquent\Model;
// Eloquent BelongsTo relationship type linking an attachment/component to AssetType and Asset.
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Represents a physical equipment attachment or component (e.g., spare hoses, blades, mounts).
 *
 * Managed by `App\Http\Controllers\AttachmentController` (`attachments.*` routes), priced in
 * `App\Services\ExpenseLedgerService`, assigned SKU codes via `App\Services\SkuGenerator`,
 * archived via `App\Services\ArchiveService`, and audited in `AuditLog::OPERATIONAL_AUDITABLE_TYPES`.
 */
class Attachment extends Model
{
    // Attach polymorphic Receipt support (`HasReceipts`) and soft-delete audit archiving (`Archivable`).
    use \App\Models\Concerns\HasReceipts, \App\Traits\Archivable;

    /**
     * Mass-assignable attributes validated and persisted by AttachmentController.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'code',            // Unique component/attachment SKU code (e.g., generated via SkuGenerator::nextComponentNumber('CMP')).
        'name',            // Descriptive name of the attachment or component.
        'type',            // Sub-classification or category label for filtering in AttachmentController::index().
        'asset_type_id',   // Optional foreign key referencing asset_types.id (compatible AssetType).
        'asset_id',        // Optional foreign key referencing assets.id (specific Asset it is mounted/assigned to).
        'quantity',        // Stock count; items with quantity > 0 and condition != 'poor' count as available.
        'unit_cost',       // Acquisition unit cost in PHP used by ExpenseLedgerService for component expenditure totals.
        'condition',       // Physical condition (e.g., excellent, good, fair, poor).
        'deleted_by',      // Foreign key referencing users.id (populated automatically by Archivable on soft delete).
        'deletion_reason', // Reason recorded when archiving this Attachment via Archivable.
    ];

    /**
     * Attribute type casts for quantity, currency precision, and timestamps.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'quantity' => 'integer',    // Cast unit quantity to integer for inventory counts and filters.
        'unit_cost' => 'decimal:2', // Cast cost to 2-decimal string for accurate financial ledger calculations.
        'created_at' => 'datetime', // Cast creation timestamp to Carbon datetime.
        'updated_at' => 'datetime', // Cast update timestamp to Carbon datetime.
    ];

    /**
     * Get the asset type this attachment is compatible with or assigned for.
     */
    public function assetType(): BelongsTo
    {
        // Links attachments.asset_type_id to asset_types.id; eager-loaded in AttachmentController and ArchiveService.
        return $this->belongsTo(AssetType::class, 'asset_type_id');
    }

    /**
     * Get the asset this attachment belongs to (inverse of `Asset::attachments()`).
     */
    public function asset(): BelongsTo
    {
        // Links attachments.asset_id to assets.id; eager-loaded in AttachmentController and ExpenseLedgerService.
        return $this->belongsTo(Asset::class, 'asset_id');
    }
}
