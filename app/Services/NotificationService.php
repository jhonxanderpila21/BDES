<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Deployment;
use App\Models\Inspection;
use App\Models\Maintenance;
use App\Models\MaintenanceSchedule;
use App\Models\ReportedAsset;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Throwable;

class NotificationService
{
    /**
     * Session key used to persist read notification IDs.
     */
    public const SESSION_READ_KEY = 'bdes_read_notifications';

    /**
     * Cache key prefix used to persist read notification IDs across logins/reloads.
     */
    public const CACHE_READ_PREFIX = 'bdes_read_notifs_user_';

    /**
     * Per-request in-memory cache of compiled notifications keyed by user ID.
     *
     * @var array<string, Collection<int, array>>
     */
    protected static array $requestCache = [];

    /**
     * Retrieve all real operational notifications compiled from application models.
     *
     * @param string|null $categoryFilter Optional category filter (e.g. 'maintenance', 'deployment', 'inspection', 'reported_asset')
     * @return Collection<int, array>
     */
    public function getAllNotifications(?string $categoryFilter = null): Collection
    {
        $cacheKey = (string) (auth()->id() ?? 'guest');

        if (!isset(static::$requestCache[$cacheKey])) {
            static::$requestCache[$cacheKey] = $this->buildAllNotifications();
        }

        $sorted = static::$requestCache[$cacheKey];

        if ($categoryFilter && $categoryFilter !== 'all') {
            if ($categoryFilter === 'unread') {
                return $sorted->where('is_read', false)->values();
            }

            return $sorted->where('category', $categoryFilter)->values();
        }

        return $sorted;
    }

    /**
     * Compile all operational notifications from application models.
     *
     * @return Collection<int, array>
     */
    protected function buildAllNotifications(): Collection
    {
        $notifications = collect();
        $today = Carbon::today();
        $readMap = array_flip($this->getReadNotificationIds());
        $currentUser = auth()->user();
        $scopeToOwnActions = $currentUser && !$currentUser->isAdmin() && !$currentUser->isViewer() && !$currentUser->hasRole('viewer', 'staff');

        try {
            // 1. Maintenance Work Orders (Overdue & Due within 7 days)
            $maintenancesQuery = Maintenance::with('asset')
                ->whereIn('status', ['scheduled', 'pending', 'in_progress'])
                ->whereNotNull('scheduled_date')
                ->orderBy('scheduled_date', 'asc');

            if ($scopeToOwnActions) {
                $uid = $currentUser->id;
                $maintenancesQuery->where(function ($q) use ($uid) {
                    $q->where('assigned_to', $uid)
                      ->orWhere('confirmed_by', $uid)
                      ->orWhere('verified_by', $uid)
                      ->orWhereHas('assignedPersonnel', fn ($pq) => $pq->where('users.id', $uid));
                });
            }

            $maintenances = $maintenancesQuery->get();

            foreach ($maintenances as $m) {
                $scheduled = Carbon::parse($m->scheduled_date);
                $isOverdue = $scheduled->lt($today);
                $isDueSoon = !$isOverdue && $scheduled->lte($today->copy()->addDays(7));
                $isExplicitHigh = in_array(strtolower($m->priority ?? ''), ['high', 'emergency', 'urgent'], true);

                if ($isOverdue || $isDueSoon || $isExplicitHigh) {
                    $id = 'maint-' . $m->id;
                    $priority = ($isOverdue || $isExplicitHigh) ? 'high' : 'medium';
                    $badgeText = $isOverdue ? 'Overdue Maintenance' : ($isExplicitHigh ? 'High Priority' : 'Due Soon');
                    $assetName = $m->asset?->name ?? 'Equipment';
                    $assetCode = $m->asset?->code ? " ({$m->asset->code})" : '';

                    $notifications->push([
                        'id' => $id,
                        'source_id' => $m->id,
                        'asset_id' => $m->asset_id,
                        'category' => 'maintenance',
                        'category_label' => 'Maintenance',
                        'title' => ($isOverdue ? 'Overdue: ' : 'Maintenance Due: ') . $assetName,
                        'description' => ($m->work_order_number ? "{$m->work_order_number}: " : '') . 
                            ($m->type ? ucfirst(str_replace('_', ' ', $m->type)) : 'Scheduled service') . 
                            " for {$assetName}{$assetCode} scheduled for {$scheduled->format('M d, Y')}.",
                        'message' => ($m->work_order_number ? "{$m->work_order_number}: " : '') . 
                            ($m->type ? ucfirst(str_replace('_', ' ', $m->type)) : 'Scheduled service') . 
                            " for {$assetName}{$assetCode} scheduled for {$scheduled->format('M d, Y')}.",
                        'priority' => $priority,
                        'badge' => $badgeText,
                        'icon' => 'fas fa-wrench',
                        'icon_bg' => $priority === 'high' ? 'bg-rose-50 text-rose-600' : 'bg-amber-50 text-amber-600',
                        'color' => $priority === 'high' ? 'bg-rose-50 text-rose-600' : 'bg-amber-50 text-amber-600',
                        'url' => $m->asset_id ? route('assets.show', $m->asset_id) : route('maintenance.index', ['tab' => 'logs']),
                        'timestamp' => ($m->created_at ? Carbon::parse($m->created_at) : $scheduled)->diffForHumans(),
                        'date' => $scheduled,
                        'sort_at' => $m->created_at ? Carbon::parse($m->created_at) : $scheduled,
                        'is_today' => $scheduled->isToday(),
                        'is_read' => isset($readMap[$id]),
                    ]);
                }
            }

            // 2. Active Deployments (Overdue & Due for return within 3 days)
            $deploymentsQuery = Deployment::with('asset')
                ->where('status', 'active')
                ->whereNotNull('expected_return_date')
                ->orderBy('expected_return_date', 'asc');

            if ($scopeToOwnActions) {
                $uid = $currentUser->id;
                $uName = $currentUser->name;
                $deploymentsQuery->where(function ($q) use ($uid, $uName) {
                    $q->where('approved_by', $uid)
                      ->orWhere('responsible_person', $uName);
                });
            }

            $deployments = $deploymentsQuery->get();

            foreach ($deployments as $d) {
                $returnDate = Carbon::parse($d->expected_return_date);
                $isOverdue = $returnDate->lt($today);
                $isDueSoon = !$isOverdue && $returnDate->lte($today->copy()->addDays(3));

                if ($isOverdue || $isDueSoon) {
                    $id = 'deploy-' . $d->id;
                    $priority = $isOverdue ? 'high' : 'medium';
                    $badgeText = $isOverdue ? 'Overdue Return' : 'Return Reminder';
                    $assetName = $d->asset?->name ?? 'Borrowed Asset';
                    $borrower = $d->responsible_person ?: ($d->assigned_team ?: 'Field Team');

                    $notifications->push([
                        'id' => $id,
                        'source_id' => $d->id,
                        'asset_id' => $d->asset_id,
                        'category' => 'deployment',
                        'category_label' => 'Deployment',
                        'title' => ($isOverdue ? 'Overdue Return: ' : 'Return Reminder: ') . $assetName,
                        'description' => "Deployed to {$borrower} at {$d->destination}. Expected return was {$returnDate->format('M d, Y')}.",
                        'message' => "Deployed to {$borrower} at {$d->destination}. Expected return was {$returnDate->format('M d, Y')}.",
                        'priority' => $priority,
                        'badge' => $badgeText,
                        'icon' => 'fas fa-truck-fast',
                        'icon_bg' => $priority === 'high' ? 'bg-rose-50 text-rose-600' : 'bg-blue-50 text-blue-600',
                        'color' => $priority === 'high' ? 'bg-rose-50 text-rose-600' : 'bg-blue-50 text-blue-600',
                        'url' => $d->asset_id ? route('assets.show', $d->asset_id) : route('deployment.index', ['status' => 'active']),
                        'timestamp' => ($d->created_at ? Carbon::parse($d->created_at) : $returnDate)->diffForHumans(),
                        'date' => $returnDate,
                        'sort_at' => $d->created_at ? Carbon::parse($d->created_at) : $returnDate,
                        'is_today' => $returnDate->isToday(),
                        'is_read' => isset($readMap[$id]),
                    ]);
                }
            }

            // 3. Preventive Maintenance Schedules (Due or Overdue)
            $schedulesQuery = MaintenanceSchedule::with('asset')
                ->whereIn('status', [MaintenanceScheduleService::STATUS_DUE, MaintenanceScheduleService::STATUS_OVERDUE])
                ->orderBy('next_due_date', 'asc');

            if ($scopeToOwnActions) {
                $schedulesQuery->where('maintenance_task', $currentUser->name);
            }

            $schedules = $schedulesQuery->get();

            foreach ($schedules as $s) {
                $dueDate = $s->next_due_date ? Carbon::parse($s->next_due_date) : null;
                $isOverdue = $s->status === MaintenanceScheduleService::STATUS_OVERDUE;
                $id = 'sched-' . $s->id;
                $priority = $isOverdue ? 'high' : 'medium';
                $assetName = $s->asset?->name ?? 'Asset';

                $notifications->push([
                    'id' => $id,
                    'source_id' => $s->id,
                    'asset_id' => $s->asset_id,
                    'category' => 'maintenance',
                    'category_label' => 'Preventive',
                    'title' => 'Preventive Schedule: ' . $assetName,
                    'description' => "Task '{$s->maintenance_task}' is marked " . strtolower($s->status) . 
                        ($dueDate ? " (Due: {$dueDate->format('M d, Y')})." : '.'),
                    'message' => "Task '{$s->maintenance_task}' is marked " . strtolower($s->status) . 
                        ($dueDate ? " (Due: {$dueDate->format('M d, Y')})." : '.'),
                    'priority' => $priority,
                    'badge' => $isOverdue ? 'Schedule Overdue' : 'Schedule Due',
                    'icon' => 'fas fa-calendar-check',
                    'icon_bg' => 'bg-rose-50 text-rose-600',
                    'color' => 'bg-rose-50 text-rose-600',
                    'url' => $s->asset_id ? route('assets.show', $s->asset_id) : route('maintenance.index', ['tab' => 'schedules']),
                    'timestamp' => ($s->created_at ? Carbon::parse($s->created_at) : ($dueDate ?? $today))->diffForHumans(),
                    'date' => $dueDate ?? $today,
                    'sort_at' => $s->created_at ? Carbon::parse($s->created_at) : ($dueDate ?? $today),
                    'is_today' => $dueDate ? $dueDate->isToday() : false,
                    'is_read' => isset($readMap[$id]),
                ]);
            }

            // 4. Scheduled Inspections (Overdue or Due within 7 days)
            $inspectionsQuery = Inspection::with('asset')
                ->where('status', 'scheduled')
                ->whereNotNull('inspection_date')
                ->where('inspection_date', '<=', $today->copy()->addDays(7)->toDateString())
                ->orderBy('inspection_date', 'asc');

            if ($scopeToOwnActions) {
                $inspectionsQuery->where('inspector', $currentUser->name);
            }

            $inspections = $inspectionsQuery->get();

            foreach ($inspections as $ins) {
                $inspDate = Carbon::parse($ins->inspection_date);
                $isOverdue = $inspDate->lt($today);
                $id = 'insp-' . $ins->id;
                $priority = $isOverdue ? 'high' : 'medium';
                $assetName = $ins->asset?->name ?? 'Equipment';

                $notifications->push([
                    'id' => $id,
                    'source_id' => $ins->id,
                    'asset_id' => $ins->asset_id,
                    'category' => 'inspection',
                    'category_label' => 'Inspection',
                    'title' => ($isOverdue ? 'Overdue Inspection: ' : 'Inspection Due: ') . $assetName,
                    'description' => "Physical inspection scheduled for {$inspDate->format('M d, Y')}" . 
                        ($ins->inspector ? " by {$ins->inspector}." : '.'),
                    'message' => "Physical inspection scheduled for {$inspDate->format('M d, Y')}" . 
                        ($ins->inspector ? " by {$ins->inspector}." : '.'),
                    'priority' => $priority,
                    'badge' => $isOverdue ? 'Overdue Inspection' : 'Inspection Due',
                    'icon' => 'fas fa-clipboard-check',
                    'icon_bg' => $priority === 'high' ? 'bg-rose-50 text-rose-600' : 'bg-purple-50 text-purple-600',
                    'color' => $priority === 'high' ? 'bg-rose-50 text-rose-600' : 'bg-purple-50 text-purple-600',
                    'url' => $ins->asset_id ? route('assets.show', $ins->asset_id) : route('maintenance.index', ['tab' => 'inspections']),
                    'timestamp' => ($ins->created_at ? Carbon::parse($ins->created_at) : $inspDate)->diffForHumans(),
                    'date' => $inspDate,
                    'sort_at' => $ins->created_at ? Carbon::parse($ins->created_at) : $inspDate,
                    'is_today' => $inspDate->isToday(),
                    'is_read' => isset($readMap[$id]),
                ]);
            }

            // 5. Open Reported Assets (Pending or For Inspection)
            $reportsQuery = ReportedAsset::with('asset')
                ->whereIn('status', ['pending', 'for_inspection'])
                ->latest('reported_date');

            if ($scopeToOwnActions) {
                $uid = $currentUser->id;
                $reportsQuery->where(function ($q) use ($uid) {
                    $q->where('reported_by', $uid)
                      ->orWhere('confirmed_by', $uid)
                      ->orWhereHas('assignedPersonnel', fn ($pq) => $pq->where('users.id', $uid));
                });
            }

            $reports = $reportsQuery->get();

            foreach ($reports as $r) {
                $reportDate = $r->reported_date ? Carbon::parse($r->reported_date) : Carbon::parse($r->created_at);
                $isDamage = in_array(strtolower($r->reported_type ?? ''), ['damage', 'lost', 'damaged'], true);
                $id = 'report-' . $r->id;
                $priority = $isDamage ? 'high' : 'medium';

                $notifications->push([
                    'id' => $id,
                    'source_id' => $r->id,
                    'asset_id' => $r->asset_id,
                    'category' => 'reported_asset',
                    'category_label' => 'Damage Report',
                    'title' => 'Reported Issue: ' . ($r->asset_name ?: 'Asset Incident'),
                    'description' => ucfirst($r->reported_type ?? 'issue') . ' status is ' . 
                        ucwords(str_replace('_', ' ', $r->status)) . ': ' . 
                        Str::limit($r->description ?? 'Requires verification.', 70),
                    'message' => ucfirst($r->reported_type ?? 'issue') . ' status is ' . 
                        ucwords(str_replace('_', ' ', $r->status)) . ': ' . 
                        Str::limit($r->description ?? 'Requires verification.', 70),
                    'priority' => $priority,
                    'badge' => $isDamage ? 'High Urgency' : 'Report Review',
                    'icon' => 'fas fa-triangle-exclamation',
                    'icon_bg' => $priority === 'high' ? 'bg-rose-50 text-rose-600' : 'bg-amber-50 text-amber-600',
                    'color' => $priority === 'high' ? 'bg-rose-50 text-rose-600' : 'bg-amber-50 text-amber-600',
                    'url' => $r->asset_id ? route('assets.show', $r->asset_id) : route('reported-assets.show', $r->id),
                    'timestamp' => ($r->created_at ? Carbon::parse($r->created_at) : $reportDate)->diffForHumans(),
                    'date' => $reportDate,
                    'sort_at' => $r->created_at ? Carbon::parse($r->created_at) : $reportDate,
                    'is_today' => $reportDate->isToday(),
                    'is_read' => isset($readMap[$id]),
                ]);
            }

            // 6. Newly Added / Registered Equipment (Assets)
            $recentAssetsQuery = Asset::with(['category', 'location'])
                ->latest('created_at')
                ->latest('id')
                ->limit(100);

            if ($scopeToOwnActions) {
                $myAssetIds = AuditLog::where('auditable_type', Asset::class)
                    ->where('event', 'created')
                    ->where('user_id', $currentUser->id)
                    ->pluck('auditable_id');
                $recentAssetsQuery->whereIn('id', $myAssetIds);
            }

            $recentAssets = $recentAssetsQuery->get();

            foreach ($recentAssets as $asset) {
                $createdAt = $asset->created_at ? Carbon::parse($asset->created_at) : now();
                $id = 'asset-new-' . $asset->id;
                $catName = $asset->category?->name ?? 'Equipment';
                $locName = $asset->location?->name ? " stored at {$asset->location->name}" : '';

                $notifications->push([
                    'id' => $id,
                    'source_id' => $asset->id,
                    'category' => 'equipment',
                    'category_label' => 'New Equipment',
                    'title' => 'New Equipment Added: ' . $asset->name,
                    'description' => "{$asset->name} ({$asset->code}) under {$catName}{$locName} has been added to the inventory.",
                    'message' => "{$asset->name} ({$asset->code}) under {$catName}{$locName} has been added to the inventory.",
                    'priority' => 'medium',
                    'severity' => 'info',
                    'badge' => 'New Equipment',
                    'icon' => 'fas fa-box-open',
                    'icon_bg' => 'bg-emerald-50 text-emerald-600',
                    'color' => 'bg-emerald-50 text-emerald-600',
                    'url' => route('assets.show', $asset->id),
                    'timestamp' => $createdAt->diffForHumans(),
                    'date' => $createdAt,
                    'sort_at' => $createdAt,
                    'is_today' => $createdAt->isToday(),
                    'is_read' => isset($readMap[$id]),
                ]);
            }

            // 7. Recent Audit Trail Broadcast Events (Deployments, Returns, Maintenance, Retired)
            $recentLogsQuery = AuditLog::with(['user', 'auditable'])
                ->whereIn('event', ['deployed', 'returned', 'maintenance_started', 'maintenance_completed', 'retired'])
                ->latest('created_at')
                ->limit(100);

            if ($scopeToOwnActions) {
                $recentLogsQuery->where('user_id', $currentUser->id);
            }

            $recentLogs = $recentLogsQuery->get();

            foreach ($recentLogs as $log) {
                $logDate = $log->created_at ? Carbon::parse($log->created_at) : now();
                $id = 'audit-' . $log->id;
                $actor = $log->user?->name ?? 'Administrator';

                [$titlePrefix, $icon, $color, $cat] = match ($log->event) {
                    'deployed'              => ['Equipment Deployed', 'fas fa-truck-ramp-box', 'bg-blue-50 text-blue-600', 'deployment'],
                    'returned'              => ['Equipment Returned', 'fas fa-rotate-left', 'bg-teal-50 text-teal-600', 'deployment'],
                    'maintenance_started'   => ['Maintenance Started', 'fas fa-screwdriver-wrench', 'bg-amber-50 text-amber-600', 'maintenance'],
                    'maintenance_completed' => ['Maintenance Completed', 'fas fa-circle-check', 'bg-emerald-50 text-emerald-600', 'maintenance'],
                    'retired'               => ['Equipment Retired', 'fas fa-box-archive', 'bg-gray-100 text-gray-600', 'equipment'],
                    default                 => ['System Update', 'fas fa-bell', 'bg-blue-50 text-blue-600', 'equipment'],
                };

                $targetUrl = route('asset-history.index');
                if ($log->auditable_type === Asset::class && $log->auditable_id) {
                    $targetUrl = route('assets.show', $log->auditable_id);
                } elseif (!empty($log->auditable?->asset_id)) {
                    $targetUrl = route('assets.show', $log->auditable->asset_id);
                }

                $notifications->push([
                    'id' => $id,
                    'source_id' => $log->id,
                    'category' => $cat,
                    'category_label' => ucfirst($cat),
                    'title' => $titlePrefix,
                    'description' => "{$log->description} (by {$actor})",
                    'message' => "{$log->description} (by {$actor})",
                    'priority' => 'low',
                    'severity' => 'info',
                    'badge' => $titlePrefix,
                    'icon' => $icon,
                    'icon_bg' => $color,
                    'color' => $color,
                    'url' => $targetUrl,
                    'timestamp' => $logDate->diffForHumans(),
                    'date' => $logDate,
                    'sort_at' => $logDate,
                    'is_today' => $logDate->isToday(),
                    'is_read' => isset($readMap[$id]),
                ]);
            }
        } catch (Throwable $e) {
            // Defensive handling: log failure quietly to prevent navbar from breaking if database has transient issues
            report($e);
        }

        // Sort by when the notification was created: latest hour first, oldest last
        return $notifications->sort(function ($a, $b) {
            $cmp = ($b['sort_at'] ?? $b['date'])->getTimestamp() <=> ($a['sort_at'] ?? $a['date'])->getTimestamp();

            // Tie-breaker: higher source id (newer record) first
            return $cmp !== 0 ? $cmp : (($b['source_id'] ?? 0) <=> ($a['source_id'] ?? 0));
        })->values();
    }

    /**
     * Retrieve a batch of notifications formatted for the navbar dropdown.
     */
    public function getRecentNotifications(int $limit = 15): array
    {
        $all = $this->getAllNotifications();
        $unreadCount = $all->where('is_read', false)->count();

        return [
            'unread_count' => $unreadCount,
            'total_count' => $all->count(),
            'items' => $all->take($limit)->values()->all(),
        ];
    }

    /**
     * Retrieve the list of IDs marked as read from user session or cache.
     */
    public function getReadNotificationIds(): array
    {
        $userId = auth()->id();
        $cached = [];
        if ($userId) {
            $cached = Cache::get(self::CACHE_READ_PREFIX . $userId, []);
            if (!is_array($cached)) {
                $cached = [];
            }
        }

        $sessionIds = session()->get(self::SESSION_READ_KEY, []);
        if (!is_array($sessionIds)) {
            $sessionIds = [];
        }

        $merged = array_values(array_unique(array_merge($cached, $sessionIds)));
        return $merged;
    }

    /**
     * Save the read notification IDs to both session and cache.
     */
    public function saveReadNotificationIds(array $ids): void
    {
        $ids = array_values(array_unique(array_filter($ids)));
        session()->put(self::SESSION_READ_KEY, $ids);

        $userId = auth()->id();
        if ($userId) {
            Cache::put(self::CACHE_READ_PREFIX . $userId, $ids, now()->addDays(60));
        }

        static::$requestCache = [];
    }

    /**
     * Mark a specific notification ID as read.
     */
    public function markAsRead(string $id): void
    {
        $read = $this->getReadNotificationIds();
        if (!in_array($id, $read, true)) {
            $read[] = $id;
            $this->saveReadNotificationIds($read);
        }
    }

    /**
     * Mark all provided notification IDs (or all active) as read.
     *
     * @param array<string>|null $ids
     */
    public function markAllAsRead(?array $ids = null): void
    {
        if ($ids === null) {
            $ids = $this->getAllNotifications()->pluck('id')->all();
        }

        $read = $this->getReadNotificationIds();
        $merged = array_unique(array_merge($read, $ids));
        $this->saveReadNotificationIds($merged);
    }
}
