<?php

// Declare the trait namespace under App\Traits.
namespace App\Traits;

// Import User model for the `deletedByUser()` BelongsTo relationship.
use App\Models\User;
// Import AuditTrailService to log `'archived'` and `'restored'` events to `audit_logs`.
use App\Services\AuditTrailService;
// Import BelongsTo relationship return type for `deletedByUser()`.
use Illuminate\Database\Eloquent\Relations\BelongsTo;
// Import Laravel's SoftDeletes trait providing `deleted_at` filtering, `restore()`, `withTrashed()`, and `onlyTrashed()`.
use Illuminate\Database\Eloquent\SoftDeletes;
// Import Auth facade to record the acting user on soft-delete and restore events.
use Illuminate\Support\Facades\Auth;
// Import Schema facade to conditionally populate `deleted_by` / `deletion_reason` when columns exist on the model's table.
use Illuminate\Support\Facades\Schema;

/**
 * Adds soft-delete archiving, metadata capture (`deleted_by`, `deletion_reason`), and automatic
 * `AuditTrailService` logging on archive/restore for Eloquent models.
 *
 * Used across `Asset`, `AssetCategory`, `AssetType`, `Attachment`, `Deployment`, `Inspection`,
 * `Location`, `Maintenance`, `MaintenanceSchedule`, `OperationalRequirement`, `ReportedAsset`, and `User`,
 * and surfaced via `ArchivedRecordController` / `ArchiveService` and `UserController::restore()`.
 */
trait Archivable
{
    // Enable Laravel Eloquent soft deletes (`deleted_at` timestamp column).
    use SoftDeletes;

    /**
     * Boot the Archivable trait for Eloquent models.
     */
    public static function bootArchivable(): void
    {
        // Hook into Eloquent's `deleting` event before `deleted_at` is persisted.
        static::deleting(function ($model) {
            // Only capture archive metadata & audit entry for soft deletes, not permanent `forceDelete()`.
            if (!$model->isForceDeleting()) {
                // Verify whether the model's underlying table defines `deleted_by` and `deletion_reason` columns.
                $hasDeletedByCol = Schema::hasColumn($model->getTable(), 'deleted_by');
                $hasReasonCol = Schema::hasColumn($model->getTable(), 'deletion_reason');

                // Default `deleted_by` to the currently authenticated user ID if not already assigned.
                if ($hasDeletedByCol && empty($model->deleted_by) && Auth::check()) {
                    $model->deleted_by = Auth::id();
                }

                // Populate `deletion_reason` from request inputs (`deletion_reason` or `reason`) or a default fallback string.
                if ($hasReasonCol && empty($model->deletion_reason)) {
                    $model->deletion_reason = request()->input('deletion_reason')
                        ?? request()->input('reason')
                        ?? 'Archived via system management interface.';
                }

                // Persist metadata quietly (without firing extra model events) before soft-deletion finishes.
                if ($model->isDirty(['deleted_by', 'deletion_reason'])) {
                    $model->saveQuietly();
                }

                // Resolve a human-readable identifier across different model conventions for audit descriptions.
                $identifier = $model->code ?? $model->work_order_number ?? $model->ticket_number ?? $model->name ?? "#{$model->getKey()}";
                $entityName = class_basename($model);

                // Write an immutable `'archived'` entry via `AuditTrailService::log()` with before/after attributes.
                AuditTrailService::log(
                    'archived',
                    $model,
                    "{$entityName} [{$identifier}] archived. Reason: " . ($model->deletion_reason ?? 'None provided.'),
                    $model->toArray(),
                    [
                        'deleted_at'      => now(),
                        'deleted_by'      => $model->deleted_by,
                        'deletion_reason' => $model->deletion_reason,
                    ],
                    $model->deleted_by ?? Auth::id()
                );
            }
        });

        // Hook into Eloquent's `restoring` event when `$model->restore()` is invoked from archives.
        static::restoring(function ($model) {
            // Build a readable identifier and short model class name for the audit log description.
            $identifier = $model->code ?? $model->work_order_number ?? $model->ticket_number ?? $model->name ?? "#{$model->getKey()}";
            $entityName = class_basename($model);

            // Log the `'restored'` event with previous archive metadata and cleared target values.
            AuditTrailService::log(
                'restored',
                $model,
                "{$entityName} [{$identifier}] restored from archives to active module.",
                [
                    'deleted_at'      => $model->deleted_at,
                    'deleted_by'      => $model->deleted_by,
                    'deletion_reason' => $model->deletion_reason,
                ],
                [
                    'deleted_at'      => null,
                    'deleted_by'      => null,
                    'deletion_reason' => null,
                ],
                Auth::id()
            );

            // Clear `deleted_by` if the column exists so the restored record has clean archive fields.
            if (Schema::hasColumn($model->getTable(), 'deleted_by')) {
                $model->deleted_by = null;
            }
            // Clear `deletion_reason` if the column exists before Eloquent saves the restored model.
            if (Schema::hasColumn($model->getTable(), 'deletion_reason')) {
                $model->deletion_reason = null;
            }
        });
    }

    /**
     * User who deleted/archived the record.
     */
    public function deletedByUser(): BelongsTo
    {
        // Relationship used by archive views/controllers to display who archived the record.
        return $this->belongsTo(User::class, 'deleted_by');
    }
}

