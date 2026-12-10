<?php

// Declare the service namespace for centralized audit logging.
namespace App\Services;

// Import the AuditLog Eloquent model representing the `audit_logs` table.
use App\Models\AuditLog;
// Import base Model so any Eloquent entity (Asset, Deployment, Maintenance, etc.) can be audited.
use Illuminate\Database\Eloquent\Model;
// Import Auth facade to default `user_id` to the currently authenticated user.
use Illuminate\Support\Facades\Auth;
// Import Request facade to capture client IP address and User-Agent metadata.
use Illuminate\Support\Facades\Request;

/**
 * Centralized audit trail logger writing polymorphic entries to `audit_logs`.
 *
 * Called across controllers (AssetController, AssetDocumentController, DeploymentController,
 * LocationController, MaintenanceController), services (ArchiveService, AssetLifecycleService),
 * and the App\Traits\Archivable trait. Logs are later surfaced in DashboardController and
 * NotificationService.
 */
class AuditTrailService
{
    /**
     * Record an audit trail log entry.
     *
     * @param string $event
     * @param Model $auditable
     * @param string|null $description
     * @param array|null $oldValues
     * @param array|null $newValues
     * @param int|null $userId
     * @return AuditLog
     */
    public static function log(
        string $event,
        Model $auditable,
        ?string $description = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?int $userId = null
    ): AuditLog {
        // Persist a new polymorphic AuditLog row capturing actor, target entity, diff, and request context.
        return AuditLog::create([
            'user_id'        => $userId ?? Auth::id(),
            'auditable_type' => get_class($auditable),
            'auditable_id'   => $auditable->getKey(),
            'event'          => $event,
            'description'    => $description ?? static::buildDefaultDescription($event, $auditable),
            'old_values'     => $oldValues,
            'new_values'     => $newValues,
            'ip_address'     => Request::ip(),
            // Truncate User-Agent string to 255 chars to fit the database column safely.
            'user_agent'     => substr(Request::userAgent() ?? '', 0, 255),
            'created_at'     => now(),
        ]);
    }

    /**
     * Build an intelligent default description for the event.
     *
     * Used whenever a caller omits a custom description in AuditTrailService::log().
     */
    protected static function buildDefaultDescription(string $event, Model $auditable): string
    {
        // Extract short model class name (e.g. "Asset", "Maintenance") for readable log messages.
        $entityName = class_basename($auditable);
        // Prefer business code or name over raw numeric primary key when identifying the record.
        $identifier = $auditable->code ?? $auditable->name ?? "#{$auditable->getKey()}";

        // Format an event-specific narrative sentence matching known system lifecycle events.
        return match ($event) {
            'created'               => "New {$entityName} {$identifier} registered in system.",
            'updated'               => "{$entityName} {$identifier} details updated.",
            'status_changed'        => "{$entityName} {$identifier} status changed to {$auditable->status}.",
            'deployed'              => "Asset {$identifier} deployed to destination.",
            'returned'              => "Asset {$identifier} returned to inventory.",
            'maintenance_started'   => "Maintenance opened for asset {$identifier}.",
            'maintenance_completed' => "Maintenance completed for asset {$identifier}.",
            'inspected'             => "Inspection recorded for asset {$identifier}.",
            'retired'               => "Asset {$identifier} decommissioned and retired.",
            'lost'                  => "Asset {$identifier} flagged as lost/missing.",
            'deleted'               => "{$entityName} {$identifier} archived or removed.",
            // Fallback formatting for custom/unlisted event names (e.g. permanently_deleted -> Permanently deleted).
            default                 => ucfirst(str_replace('_', ' ', $event)) . " on {$entityName} {$identifier}.",
        };
    }
}
