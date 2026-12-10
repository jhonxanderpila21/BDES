<?php

// Declare the model concern (trait) namespace shared across costed and documented domain models.
namespace App\Models\Concerns;

// Target polymorphic Receipt model storing uploaded proof-of-cost files (served via ReceiptController).
use App\Models\Receipt;
// Eloquent MorphMany relationship type allowing multiple Receipt rows per parent model.
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Add to any model that carries a cost so it can hold proof-of-cost files.
 *
 * Used by `Asset`, `Accessory`, `AssetAccessory`, `AssetNeed`, `Attachment`, `Deployment`,
 * `Inspection`, `Maintenance`, `MaintenanceSchedule`, `OperationalRequirement`,
 * `OperationalRequirementRestock`, and `ReportedAsset`, and populated via `ReceiptService::attachFromRequest()`.
 */
trait HasReceipts
{
    /**
     * Laravel trait boot hook automatically invoked when the consuming model boots.
     */
    public static function bootHasReceipts(): void
    {
        // Hard deletes clean up receipts; soft deletes keep evidence for audit.
        static::deleting(function ($model) {
            // If the model uses SoftDeletes (e.g. via Archivable) and is only being archived, keep receipts intact.
            if (method_exists($model, 'isForceDeleting') && ! $model->isForceDeleting()) {
                return;
            }
            // Fetch and delete each Receipt individually so Receipt::deleting() cleans up unshared files on disk.
            $model->receipts()->get()->each->delete();
        });
    }

    /**
     * Get all proof-of-cost receipts attached to this model, ordered newest first.
     */
    public function receipts(): MorphMany
    {
        // Polymorphic relation matching receipts.receiptable_type and receipts.receiptable_id, sorted by latest().
        return $this->morphMany(Receipt::class, 'receiptable')->latest();
    }
}

