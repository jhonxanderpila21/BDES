<?php

// Declare the service namespace so ArchivedRecordController and other callers can import ArchiveService.
namespace App\Services;

// Import Eloquent models managed in the centralized soft-delete Archive Center.
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetType;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Deployment;
use App\Models\Inspection;
use App\Models\Location;
use App\Models\Maintenance;
use App\Models\MaintenanceSchedule;
use App\Models\OperationalRequirement;
use App\Models\ReportedAsset;
use App\Models\User;
// Import Carbon for formatting and comparing soft-deletion timestamps.
use Carbon\Carbon;
// Import base Eloquent Model type-hint for generic record handling across modules.
use Illuminate\Database\Eloquent\Model;
// Import LengthAwarePaginator to paginate unified multi-model archive search results.
use Illuminate\Pagination\LengthAwarePaginator;
// Import Collection for accumulating and sorting records across multiple models.
use Illuminate\Support\Collection;
// Import Auth facade to record the acting administrator ID during permanent deletions.
use Illuminate\Support\Facades\Auth;

/**
 * Central service powering the Archived Records center (used by ArchivedRecordController).
 *
 * Aggregates soft-deleted (trashed) records across all Archivable modules, computes KPI
 * metrics, enforces referential safety checks before permanent deletion, and handles
 * restoration and permanent removal with audit trail logging via AuditTrailService.
 */
class ArchiveService
{
    /**
     * Supported modules registry.
     *
     * Maps each archive module key to its Eloquent model, display metadata (label, icon, color
     * used in archived-records views), searchable name/code columns, and eager-load relations.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function registry(): array
    {
        // Return the master configuration map consumed by ArchivedRecordController::index() and helper methods.
        return [
            // Physical disaster response assets module configuration.
            'assets' => [
                'key'         => 'assets',
                'label'       => 'Assets Registry',
                'model'       => Asset::class,
                'name_field'  => 'name',
                'code_field'  => 'code',
                'icon'        => 'fas fa-boxes-stacked',
                'color'       => 'blue',
                // Eager load category, type, location, and deletedByUser to avoid N+1 queries in archive tables.
                'with'        => ['category', 'type', 'location', 'deletedByUser'],
            ],
            // Equipment attachments / components module configuration.
            'attachments' => [
                'key'         => 'attachments',
                'label'       => 'Components & Parts',
                'model'       => Attachment::class,
                'name_field'  => 'name',
                'code_field'  => 'id',
                'icon'        => 'fas fa-puzzle-piece',
                'color'       => 'indigo',
                // Eager load parent asset and the user who archived the component.
                'with'        => ['asset', 'deletedByUser'],
            ],
            // Operational supply requirements module configuration.
            'operational_requirements' => [
                'key'         => 'operational_requirements',
                'label'       => 'Operational Requirements',
                'model'       => OperationalRequirement::class,
                'name_field'  => 'requirement_type',
                'code_field'  => 'id',
                'icon'        => 'fas fa-list-check',
                'color'       => 'amber',
                // Eager load linked AssetType and archiving user.
                'with'        => ['assetType', 'deletedByUser'],
            ],
            // Maintenance work orders module configuration.
            'maintenances' => [
                'key'         => 'maintenances',
                'label'       => 'Maintenance',
                'model'       => Maintenance::class,
                'name_field'  => 'type',
                'code_field'  => 'work_order_number',
                'icon'        => 'fas fa-screwdriver-wrench',
                'color'       => 'purple',
                // Eager load parent asset and archiving user.
                'with'        => ['asset', 'deletedByUser'],
            ],
            // Physical inspection records module configuration.
            'inspections' => [
                'key'         => 'inspections',
                'label'       => 'Inspections',
                'model'       => Inspection::class,
                'name_field'  => 'findings',
                'code_field'  => 'id',
                'icon'        => 'fas fa-clipboard-check',
                'color'       => 'teal',
                // Eager load inspected asset and archiving user.
                'with'        => ['asset', 'deletedByUser'],
            ],
            // Recurring preventive maintenance schedules module configuration.
            'maintenance_schedules' => [
                'key'         => 'maintenance_schedules',
                'label'       => 'Maintenance Schedules',
                'model'       => MaintenanceSchedule::class,
                'name_field'  => 'maintenance_task',
                'code_field'  => 'id',
                'icon'        => 'fas fa-calendar-check',
                'color'       => 'violet',
                // Eager load scheduled asset and archiving user.
                'with'        => ['asset', 'deletedByUser'],
            ],
            // Field deployment records module configuration.
            'deployments' => [
                'key'         => 'deployments',
                'label'       => 'Deployments',
                'model'       => Deployment::class,
                'name_field'  => 'destination',
                'code_field'  => 'id',
                'icon'        => 'fas fa-truck-ramp-box',
                'color'       => 'emerald',
                // Eager load deployed asset and archiving user.
                'with'        => ['asset', 'deletedByUser'],
            ],
            // Reported incident/damage records module configuration.
            'reported_assets' => [
                'key'         => 'reported_assets',
                'label'       => 'Reported Assets',
                'model'       => ReportedAsset::class,
                'name_field'  => 'description',
                'code_field'  => 'id',
                'icon'        => 'fas fa-flag',
                'color'       => 'rose',
                // Eager load referenced asset and archiving user.
                'with'        => ['asset', 'deletedByUser'],
            ],
            // Storage and barangay locations module configuration.
            'locations' => [
                'key'         => 'locations',
                'label'       => 'Locations',
                'model'       => Location::class,
                'name_field'  => 'name',
                'code_field'  => 'id',
                'icon'        => 'fas fa-location-dot',
                'color'       => 'cyan',
                // Eager load archiving user relation.
                'with'        => ['deletedByUser'],
            ],
            // Asset categories lookup module configuration.
            'asset_categories' => [
                'key'         => 'asset_categories',
                'label'       => 'Asset Categories',
                'model'       => AssetCategory::class,
                'name_field'  => 'name',
                'code_field'  => 'id',
                'icon'        => 'fas fa-tags',
                'color'       => 'slate',
                // Eager load archiving user relation.
                'with'        => ['deletedByUser'],
            ],
            // Asset types lookup module configuration.
            'asset_types' => [
                'key'         => 'asset_types',
                'label'       => 'Asset Types',
                'model'       => AssetType::class,
                'name_field'  => 'name',
                'code_field'  => 'id',
                'icon'        => 'fas fa-layer-group',
                'color'       => 'fuchsia',
                // Eager load parent category and archiving user.
                'with'        => ['category', 'deletedByUser'],
            ],
            // System user accounts module configuration.
            'users' => [
                'key'         => 'users',
                'label'       => 'Users',
                'model'       => User::class,
                'name_field'  => 'name',
                'code_field'  => 'username',
                'icon'        => 'fas fa-users-gear',
                'color'       => 'orange',
                // Eager load archiving user relation.
                'with'        => ['deletedByUser'],
            ],
        ];
    }

    /**
     * Compute summary metrics for the archive center.
     *
     * Called by ArchivedRecordController::index() to populate KPI cards at the top of the page.
     */
    public static function getMetrics(): array
    {
        // Load all registered archive modules.
        $registry = static::registry();
        // Initialize running total across every module.
        $total = 0;
        // Compute cutoff timestamp for items archived within the last 30 days.
        $thirtyDaysAgo = now()->subDays(30);
        // Initialize running count of recently archived records.
        $recent = 0;

        // Iterate through each module and count soft-deleted records.
        foreach ($registry as $conf) {
            // Resolve the Eloquent model class string from module configuration.
            $modelClass = $conf['model'];
            // Count only soft-deleted rows for this model.
            $count = $modelClass::onlyTrashed()->count();
            // Add this module's trashed count to the global total.
            $total += $count;
            // Count rows soft-deleted within the past 30 days and accumulate.
            $recent += $modelClass::onlyTrashed()->where('deleted_at', '>=', $thirtyDaysAgo)->count();
        }

        // Return KPI payload expected by ArchivedRecordController and its index view.
        return [
            'total_archived'      => $total,
            'archived_assets'     => Asset::onlyTrashed()->count(),
            'archived_work_orders'=> Maintenance::onlyTrashed()->count(),
            'archived_recent'     => $recent,
        ];
    }

    /**
     * Query archived records with unified formatting, filtering, and pagination.
     *
     * Normalizes heterogeneous models into standardized objects so the Archive Center table
     * can filter, sort by deleted_at, and paginate across all modules in one view.
     */
    public static function getArchivedRecords(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        // Retrieve module definitions from the central registry.
        $registry = static::registry();
        // Determine which module filter was requested ('all' queries every registered module).
        $selectedModule = $filters['module'] ?? 'all';
        // Normalize free-text search query.
        $search = trim($filters['search'] ?? '');
        // Optional user ID filter for who performed the soft deletion.
        $deletedBy = $filters['deleted_by'] ?? null;
        // Quick preset date range filter ('all', 'today', '7days', '30days').
        $dateFilter = $filters['date_filter'] ?? 'all';

        // Resolve start-of-window Carbon threshold when a preset date filter is active.
        $startDate = null;
        if ($dateFilter === 'today') {
            $startDate = now()->startOfDay();
        } elseif ($dateFilter === '7days') {
            $startDate = now()->subDays(7)->startOfDay();
        } elseif ($dateFilter === '30days') {
            $startDate = now()->subDays(30)->startOfDay();
        }

        // Collect normalized archived record objects from all matching modules.
        $allResults = collect();

        // Restrict query loop to a single module when a valid module key is selected.
        $modulesToQuery = ($selectedModule !== 'all' && isset($registry[$selectedModule]))
            ? [$selectedModule => $registry[$selectedModule]]
            : $registry;

        // Query trashed rows for each targeted module and map them to a uniform DTO structure.
        foreach ($modulesToQuery as $key => $conf) {
            // Resolve the model class and start an onlyTrashed() query with eager-loaded relations.
            $modelClass = $conf['model'];
            $query = $modelClass::onlyTrashed()->with($conf['with'] ?? []);

            // Filter by the user who archived the record if specified.
            if ($deletedBy) {
                $query->where('deleted_by', $deletedBy);
            }

            // Apply quick preset start date filter if selected.
            if ($startDate) {
                $query->where('deleted_at', '>=', $startDate);
            }

            // Apply explicit custom start date filter when provided.
            if (!empty($filters['date_from'])) {
                $query->whereDate('deleted_at', '>=', $filters['date_from']);
            }
            // Apply explicit custom end date filter when provided.
            if (!empty($filters['date_to'])) {
                $query->whereDate('deleted_at', '<=', $filters['date_to']);
            }

            // Apply search filter across the module's name field, deletion reason, code field, and numeric ID.
            if ($search !== '') {
                $nameField = $conf['name_field'];
                $codeField = $conf['code_field'];

                // Group OR conditions in a nested closure so prior WHERE constraints remain intact.
                $query->where(function ($q) use ($search, $nameField, $codeField) {
                    $q->where($nameField, 'like', "%{$search}%")
                      ->orWhere('deletion_reason', 'like', "%{$search}%");

                    // Search dedicated code column (e.g. asset code, work_order_number, username) when distinct from id.
                    if ($codeField && $codeField !== 'id') {
                        $q->orWhere($codeField, 'like', "%{$search}%");
                    }
                    // Allow direct numeric ID lookup when search input is numeric.
                    if (is_numeric($search)) {
                        $q->orWhere('id', (int) $search);
                    }
                });
            }

            // Fetch matching soft-deleted records ordered newest-archived first.
            $items = $query->latest('deleted_at')->get();

            // Transform each model instance into a uniform plain object for the Archive Center table.
            foreach ($items as $item) {
                $rawId = $item->id;
                $formattedId = static::formatRecordId($conf, $item);
                $displayName = static::formatRecordName($conf, $item);

                // Push standardized row payload including composite key, module badges, and actor metadata.
                $allResults->push((object) [
                    'id'               => "{$key}-{$rawId}",
                    'raw_id'           => $rawId,
                    'module_key'       => $key,
                    'module_label'     => $conf['label'],
                    'module_icon'      => $conf['icon'],
                    'module_color'     => $conf['color'],
                    'record_id'        => $formattedId,
                    'record_name'      => $displayName,
                    'deletion_reason'  => $item->deletion_reason ?? 'Archived via system management interface.',
                    'deleted_by_id'    => $item->deleted_by,
                    'deleted_by_name'  => $item->deletedByUser?->name ?? 'System / Administrator',
                    'deleted_at'       => $item->deleted_at ? Carbon::parse($item->deleted_at) : null,
                    'model'            => $item,
                ]);
            }
        }

        // Sort descending by deleted_at
        $sorted = $allResults->sortByDesc(function ($item) {
            // Convert Carbon date to Unix timestamp (defaulting to 0 if null) for stable sorting.
            return $item->deleted_at ? $item->deleted_at->timestamp : 0;
        })->values();

        // Read current page number from the HTTP query string and slice the sorted collection.
        $page = (int) request()->get('page', 1);
        $paginatedItems = $sorted->forPage($page, $perPage)->values();

        // Wrap sliced items in Laravel's LengthAwarePaginator pointing to route('archived-records.index').
        return new LengthAwarePaginator(
            $paginatedItems,
            $sorted->count(),
            $perPage,
            $page,
            [
                'path'     => route('archived-records.index'),
                'pageName' => 'page',
                'query'    => request()->query(),
            ]
        );
    }

    /**
     * Format display identifier for a record.
     *
     * Uses the module's custom code field (e.g. asset code or work order number) when present,
     * falling back to zero-padded #0001 IDs.
     */
    protected static function formatRecordId(array $conf, Model $item): string
    {
        // Check if this module defines a non-ID business code column that has a non-empty value.
        $codeField = $conf['code_field'];
        if ($codeField && $codeField !== 'id' && !empty($item->{$codeField})) {
            return (string) $item->{$codeField};
        }

        // Default to zero-padded 4-digit primary key format (e.g. #0042).
        return '#' . str_pad((string) $item->id, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Format human-readable title/name for a record.
     *
     * Synthesizes contextual titles for transactional records (maintenances, deployments,
     * inspections) by combining action details with the linked asset name.
     */
    protected static function formatRecordName(array $conf, Model $item): string
    {
        // Read the configured primary name attribute from the model.
        $nameField = $conf['name_field'];
        $val = $item->{$nameField} ?? null;

        // Format maintenance work orders as "<Type> - <Asset Name>".
        if ($conf['key'] === 'maintenances') {
            $assetName = $item->asset?->name ?? 'Equipment';
            return ucfirst($item->type ?? 'Maintenance') . " - {$assetName}";
        }

        // Format deployments with destination and deployed asset name.
        if ($conf['key'] === 'deployments') {
            $assetName = $item->asset?->name ?? 'Asset';
            return "Deployment to " . ($item->destination ?? 'Field') . " ({$assetName})";
        }

        // Format inspections with inspector name and inspected asset name.
        if ($conf['key'] === 'inspections') {
            $assetName = $item->asset?->name ?? 'Asset';
            return "Inspection by " . ($item->inspector ?? 'Staff') . " ({$assetName})";
        }

        // Return the raw field value or a generic fallback identifier when empty.
        return $val ? (string) $val : "Record #{$item->id}";
    }

    /**
     * Safety check before permanent deletion.
     *
     * Prevents force-deleting records that still have linked financial, operational,
     * accountability, or audit trail dependencies in the database.
     *
     * @return array{allowed: bool, reason: string|null}
     */
    public static function canPermanentlyDelete(string $moduleKey, Model $record): array
    {
        // Evaluate module-specific referential integrity rules.
        switch ($moduleKey) {
            case 'assets':
                // Block deletion if financial expense records reference this asset.
                if (method_exists($record, 'expenses') && $record->expenses()->exists()) {
                    return [
                        'allowed' => false,
                        'reason'  => "Cannot permanently delete asset [{$record->code}]: Linked financial expense records exist and must be preserved for accountability.",
                    ];
                }
                // Block deletion if historical deployment logs reference this asset.
                if ($record->deployments()->exists()) {
                    return [
                        'allowed' => false,
                        'reason'  => "Cannot permanently delete asset [{$record->code}]: Linked historical deployment records exist and must be preserved for accountability.",
                    ];
                }
                // Block deletion if historical maintenance work orders reference this asset.
                if ($record->maintenance()->exists()) {
                    return [
                        'allowed' => false,
                        'reason'  => "Cannot permanently delete asset [{$record->code}]: Linked historical maintenance records exist.",
                    ];
                }
                // Block deletion if safety inspection records reference this asset.
                if ($record->inspections()->exists()) {
                    return [
                        'allowed' => false,
                        'reason'  => "Cannot permanently delete asset [{$record->code}]: Linked safety inspection reports exist.",
                    ];
                }
                break;

            case 'maintenances':
                // Block deletion if spare parts consumption records are tied to this work order.
                if (method_exists($record, 'parts') && $record->parts()->exists()) {
                    return [
                        'allowed' => false,
                        'reason'  => "Cannot permanently delete maintenance [{$record->work_order_number}]: Parts & materials consumption is recorded.",
                    ];
                }
                // Block deletion if financial receipts/invoices are attached to this work order.
                if (method_exists($record, 'receipts') && $record->receipts()->exists()) {
                    return [
                        'allowed' => false,
                        'reason'  => "Cannot permanently delete maintenance [{$record->work_order_number}]: Expense receipts and invoices are attached.",
                    ];
                }
                break;

            case 'deployments':
                // Block deletion if return verification logs depend on this deployment.
                if (method_exists($record, 'returns') && $record->returns()->exists()) {
                    return [
                        'allowed' => false,
                        'reason'  => "Cannot permanently delete deployment #{$record->id}: Return verification records are linked to this deployment.",
                    ];
                }
                break;

            case 'users':
                // Block deletion if the user authored AuditLog entries needed for accountability.
                if (AuditLog::where('user_id', $record->id)->exists()) {
                    return [
                        'allowed' => false,
                        'reason'  => "Cannot permanently delete user [{$record->name}]: Historical audit logs and official actions are signed by this account.",
                    ];
                }
                break;

            case 'locations':
                // Block deletion if any active or soft-deleted asset points to this location.
                if (Asset::withTrashed()->where('location_id', $record->id)->exists()) {
                    return [
                        'allowed' => false,
                        'reason'  => "Cannot permanently delete location [{$record->name}]: Active or archived assets are assigned to this location.",
                    ];
                }
                break;

            case 'asset_categories':
                // Block deletion if any active or soft-deleted asset belongs to this category.
                if (Asset::withTrashed()->where('category_id', $record->id)->exists()) {
                    return [
                        'allowed' => false,
                        'reason'  => "Cannot permanently delete category [{$record->name}]: Active or archived assets are categorized under this entry.",
                    ];
                }
                break;

            case 'asset_types':
                // Block deletion if any active or soft-deleted asset uses this asset type.
                if (Asset::withTrashed()->where('asset_type_id', $record->id)->exists()) {
                    return [
                        'allowed' => false,
                        'reason'  => "Cannot permanently delete type [{$record->name}]: Active or archived assets are registered under this type.",
                    ];
                }
                break;
        }

        // No blocking references exist; permanent deletion is permitted.
        return [
            'allowed' => true,
            'reason'  => null,
        ];
    }

    /**
     * Restore an archived record.
     *
     * Invoked by ArchivedRecordController::restore() to un-delete a soft-deleted record.
     */
    public static function restore(string $moduleKey, int|string $id): Model
    {
        // Validate the module key against the archive registry.
        $registry = static::registry();
        if (!isset($registry[$moduleKey])) {
            throw new \InvalidArgumentException("Invalid archive module: {$moduleKey}");
        }

        // Look up the soft-deleted record (throws ModelNotFoundException if missing/active).
        $modelClass = $registry[$moduleKey]['model'];
        $record = $modelClass::onlyTrashed()->findOrFail($id);

        // Clear deleted_at (and trigger Archivable trait's restored audit/metadata hooks).
        $record->restore();

        // Return the restored Eloquent model to the controller.
        return $record;
    }

    /**
     * Permanently delete an archived record with strict safety enforcement.
     *
     * Invoked by ArchivedRecordController::forceDestroy(). Logs a snapshot in AuditTrailService
     * immediately before executing forceDelete().
     */
    public static function forceDelete(string $moduleKey, int|string $id): Model
    {
        // Validate the module key against the archive registry.
        $registry = static::registry();
        if (!isset($registry[$moduleKey])) {
            throw new \InvalidArgumentException("Invalid archive module: {$moduleKey}");
        }

        // Retrieve the soft-deleted record or fail with 404.
        $modelClass = $registry[$moduleKey]['model'];
        $record = $modelClass::onlyTrashed()->findOrFail($id);

        // Enforce referential integrity rules; abort with DomainException if blocked.
        $check = static::canPermanentlyDelete($moduleKey, $record);
        if (!$check['allowed']) {
            throw new \DomainException($check['reason']);
        }

        // Build a human-readable identifier and model basename for the permanent audit record.
        $identifier = $record->code ?? $record->work_order_number ?? $record->name ?? "#{$record->id}";
        $entityName = class_basename($record);

        // Record full old attributes in AuditTrailService before the row is purged from the DB.
        AuditTrailService::log(
            'permanently_deleted',
            $record,
            "{$entityName} [{$identifier}] permanently deleted from system archives.",
            $record->toArray(),
            null,
            Auth::id()
        );

        // Permanently remove the record from the database.
        $record->forceDelete();

        // Return the purged model instance (with in-memory attributes) for controller feedback.
        return $record;
    }

    /**
     * Return structured details of an archived record for the View modal.
     *
     * Called by ArchivedRecordController::show() to return JSON metadata, formatted attributes,
     * and permanent-delete eligibility status for the UI modal.
     */
    public static function getRecordDetails(string $moduleKey, int|string $id): array
    {
        // Validate module key against the registry.
        $registry = static::registry();
        if (!isset($registry[$moduleKey])) {
            throw new \InvalidArgumentException("Invalid archive module: {$moduleKey}");
        }

        // Fetch the trashed record along with its configured eager-loaded relations.
        $conf = $registry[$moduleKey];
        $modelClass = $conf['model'];
        $record = $modelClass::onlyTrashed()->with($conf['with'] ?? [])->findOrFail($id);

        // Build a cleaned, display-friendly key-value map of scalar record attributes.
        $attributes = [];
        $rawAttributes = $record->toArray();

        // Omit internal / sensitive / redundant keys
        $omit = ['password', 'remember_token', 'deleted_at', 'deleted_by', 'deletion_reason'];
        foreach ($rawAttributes as $k => $v) {
            // Skip sensitive auth secrets and archive metadata shown separately in the modal header.
            if (in_array($k, $omit, true)) continue;
            // Skip nested relation arrays/objects so only scalar columns appear in the key-value list.
            if (is_array($v) || is_object($v)) continue;
            // Convert snake_case column names to Title Case and substitute 'N/A' for empty values.
            $attributes[ucwords(str_replace('_', ' ', $k))] = $v !== null && $v !== '' ? (string) $v : 'N/A';
        }

        // Evaluate whether the user is allowed to permanently delete this record from the modal.
        $safetyCheck = static::canPermanentlyDelete($moduleKey, $record);

        // Return the complete JSON-ready structure consumed by the Archived Records View modal.
        return [
            'id'                  => $record->id,
            'module_key'          => $moduleKey,
            'module_label'        => $conf['label'],
            'module_icon'         => $conf['icon'],
            'module_color'        => $conf['color'],
            'record_id'           => static::formatRecordId($conf, $record),
            'record_name'         => static::formatRecordName($conf, $record),
            'deletion_reason'     => $record->deletion_reason ?? 'Archived via system management interface.',
            'deleted_by_name'     => $record->deletedByUser?->name ?? 'System / Administrator',
            'deleted_by_email'    => $record->deletedByUser?->email ?? null,
            'deleted_at'          => $record->deleted_at ? Carbon::parse($record->deleted_at)->format('M d, Y h:i A') : 'N/A',
            'deleted_at_relative' => $record->deleted_at ? Carbon::parse($record->deleted_at)->diffForHumans() : 'N/A',
            'created_at'          => $record->created_at ? Carbon::parse($record->created_at)->format('M d, Y h:i A') : 'N/A',
            'can_permanently_delete' => $safetyCheck['allowed'],
            'permanent_delete_block_reason' => $safetyCheck['reason'],
            'attributes'          => $attributes,
        ];
    }
}
