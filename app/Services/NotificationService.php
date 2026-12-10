<?php

// Declare the service namespace for in-app operational notification aggregation.
namespace App\Services;

// Import all operational Eloquent models surfaced as real-time alerts and activity notifications.
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Deployment;
use App\Models\Inspection;
use App\Models\Maintenance;
use App\Models\MaintenanceSchedule;
use App\Models\ReportedAsset;
// Import Carbon for date threshold math and human-readable relative timestamps.
use Carbon\Carbon;
// Import Collection to assemble, filter, and sort heterogeneous notification arrays.
use Illuminate\Support\Collection;
// Import Cache and Route facades (Cache persists read-state across sessions/logins).
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
// Import Str for truncating long incident descriptions in notification previews.
use Illuminate\Support\Str;
// Import Throwable to catch transient DB errors without breaking the global navbar view composer.
use Throwable;

/**
 * Compiles live operational notifications for the navbar dropdown and Notifications center.
 *
 * Bound in AppServiceProvider (view composer sharing `navbarNotifications`) and injected into
 * NotificationController (index, recent polling/dropdown, mark-as-read, mark-all-read).
 */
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
     * Prevents repeated database compilation when both AppServiceProvider view composer and
     * NotificationController read notifications within the same HTTP request.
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
        // Key the in-memory cache by authenticated user ID (or 'guest') so read flags match the actor.
        $cacheKey = (string) (auth()->id() ?? 'guest');

        // Compile notifications once per request per user, then reuse cached collection.
        if (!isset(static::$requestCache[$cacheKey])) {
            static::$requestCache[$cacheKey] = $this->buildAllNotifications();
        }

        $sorted = static::$requestCache[$cacheKey];

        // Optionally filter by 'unread' or by a specific category slug (e.g. 'maintenance', 'deployment').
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
     * Aggregates 7 operational sources (maintenance work orders, active deployment returns,
     * preventive schedules, inspections, reported assets, new equipment, and audit trail events)
     * and sorts unread items first, newest date descending.
     *
     * @return Collection<int, array>
     */
    protected function buildAllNotifications(): Collection
    {
        // Initialize collection for normalized notification items and lookup map of read IDs.
        $notifications = collect();
        $today = Carbon::today();
        $readMap = array_flip($this->getReadNotificationIds());

        try {
            // 1. Maintenance Work Orders (Overdue & Due within 7 days)
            $maintenances = Maintenance::with('asset')
                ->whereIn('status', ['scheduled', 'pending', 'in_progress'])
                ->whereNotNull('scheduled_date')
                ->orderBy('scheduled_date', 'asc')
                ->get();

            foreach ($maintenances as $m) {
                $scheduled = Carbon::parse($m->scheduled_date);
                $isOverdue = $scheduled->lt($today);
                $isDueSoon = !$isOverdue && $scheduled->lte($today->copy()->addDays(7));
                $isExplicitHigh = in_array(strtolower($m->priority ?? ''), ['high', 'emergency', 'urgent'], true);

                // Emit notification only if the work order is overdue, due within 7 days, or high/urgent priority.
                if ($isOverdue || $isDueSoon || $isExplicitHigh) {
                    $id = 'maint-' . $m->id;
                    $priority = ($isOverdue || $isExplicitHigh) ? 'high' : 'medium';
                    $badgeText = $isOverdue ? 'Overdue Maintenance' : ($isExplicitHigh ? 'High Priority' : 'Due Soon');
                    $assetName = $m->asset?->name ?? 'Equipment';
                    $assetCode = $m->asset?->code ? " ({$m->asset->code})" : '';

                    // Push standardized notification payload linking to asset detail or maintenance logs.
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
            $deployments = Deployment::with('asset')
                ->where('status', 'active')
                ->whereNotNull('expected_return_date')
                ->orderBy('expected_return_date', 'asc')
                ->get();

            foreach ($deployments as $d) {
                $returnDate = Carbon::parse($d->expected_return_date);
                $isOverdue = $returnDate->lt($today);
                $isDueSoon = !$isOverdue && $returnDate->lte($today->copy()->addDays(3));

                // Notify when an active field deployment is overdue or expected back within 3 days.
                if ($isOverdue || $isDueSoon) {
                    $id = 'deploy-' . $d->id;
                    $priority = $isOverdue ? 'high' : 'medium';
                    $badgeText = $isOverdue ? 'Overdue Return' : 'Return Reminder';
                    $assetName = $d->asset?->name ?? 'Borrowed Asset';
                    $borrower = $d->responsible_person ?: ($d->assigned_team ?: 'Field Team');

                    // Push standardized deployment return reminder payload.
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
            $schedules = MaintenanceSchedule::with('asset')
                ->whereIn('status', [MaintenanceScheduleService::STATUS_DUE, MaintenanceScheduleService::STATUS_OVERDUE])
                ->orderBy('next_due_date', 'asc')
                ->get();

            foreach ($schedules as $s) {
                $dueDate = $s->next_due_date ? Carbon::parse($s->next_due_date) : null;
                $isOverdue = $s->status === MaintenanceScheduleService::STATUS_OVERDUE;
                $id = 'sched-' . $s->id;
                $priority = $isOverdue ? 'high' : 'medium';
                $assetName = $s->asset?->name ?? 'Asset';

                // Push standardized preventive schedule notification linking to asset or maintenance schedules tab.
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
            $inspections = Inspection::with('asset')
                ->where('status', 'scheduled')
                ->whereNotNull('inspection_date')
                ->where('inspection_date', '<=', $today->copy()->addDays(7)->toDateString())
                ->orderBy('inspection_date', 'asc')
                ->get();

            foreach ($inspections as $ins) {
                $inspDate = Carbon::parse($ins->inspection_date);
                $isOverdue = $inspDate->lt($today);
                $id = 'insp-' . $ins->id;
                $priority = $isOverdue ? 'high' : 'medium';
                $assetName = $ins->asset?->name ?? 'Equipment';

                // Push standardized inspection alert linking to asset detail or maintenance inspections tab.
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
            $reports = ReportedAsset::with('asset')
                ->whereIn('status', ['pending', 'for_inspection'])
                ->latest('reported_date')
                ->get();

            foreach ($reports as $r) {
                $reportDate = $r->reported_date ? Carbon::parse($r->reported_date) : Carbon::parse($r->created_at);
                // Escalate priority to high when the incident involves damage or loss.
                $isDamage = in_array(strtolower($r->reported_type ?? ''), ['damage', 'lost', 'damaged'], true);
                $id = 'report-' . $r->id;
                $priority = $isDamage ? 'high' : 'medium';

                // Push standardized reported-asset notification linking to asset or reported-assets.show.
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
            $recentAssets = Asset::with(['category', 'location'])
                ->latest('created_at')
                ->latest('id')
                ->limit(100)
                ->get();

            foreach ($recentAssets as $asset) {
                $createdAt = $asset->created_at ? Carbon::parse($asset->created_at) : now();
                $id = 'asset-new-' . $asset->id;
                $catName = $asset->category?->name ?? 'Equipment';
                $locName = $asset->location?->name ? " stored at {$asset->location->name}" : '';

                // Push informational notification announcing newly registered inventory assets.
                $notifications->push([
                    'id' => $id,
                    'source_id' => $asset->id,
                    'asset_id' => $asset->id,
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
            $recentLogs = AuditLog::with(['user', 'auditable'])
                ->whereIn('event', ['deployed', 'returned', 'maintenance_started', 'maintenance_completed', 'retired'])
                ->latest('created_at')
                ->limit(100)
                ->get();

            foreach ($recentLogs as $log) {
                $logDate = $log->created_at ? Carbon::parse($log->created_at) : now();
                $id = 'audit-' . $log->id;
                $actor = $log->user?->name ?? 'Administrator';

                // Map each audit event type to its UI title, FontAwesome icon, badge color, and filter category.
                [$titlePrefix, $icon, $color, $cat] = match ($log->event) {
                    'deployed'              => ['Equipment Deployed', 'fas fa-truck-ramp-box', 'bg-blue-50 text-blue-600', 'deployment'],
                    'returned'              => ['Equipment Returned', 'fas fa-rotate-left', 'bg-teal-50 text-teal-600', 'deployment'],
                    'maintenance_started'   => ['Maintenance Started', 'fas fa-screwdriver-wrench', 'bg-amber-50 text-amber-600', 'maintenance'],
                    'maintenance_completed' => ['Maintenance Completed', 'fas fa-circle-check', 'bg-emerald-50 text-emerald-600', 'maintenance'],
                    'retired'               => ['Equipment Retired', 'fas fa-box-archive', 'bg-gray-100 text-gray-600', 'equipment'],
                    default                 => ['System Update', 'fas fa-bell', 'bg-blue-50 text-blue-600', 'equipment'],
                };

                // Resolve destination URL to the referenced asset when possible, or fall back to asset-history.index.
                $targetUrl = route('asset-history.index');
                if ($log->auditable_type === Asset::class && $log->auditable_id) {
                    $targetUrl = route('assets.show', $log->auditable_id);
                } elseif (!empty($log->auditable?->asset_id)) {
                    $targetUrl = route('assets.show', $log->auditable->asset_id);
                }

                // Push standardized activity broadcast notification item.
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
     *
     * Used by AppServiceProvider view composer and NotificationController::recent().
     */
    public function getRecentNotifications(int $limit = 15): array
    {
        // Load full compiled notifications list (cached per request) and compute unread counter.
        $all = $this->getAllNotifications();
        $unreadCount = $all->where('is_read', false)->count();

        // Return summary counts and top $limit notification items for the navbar dropdown.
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
        // Load persisted read IDs from user cache (survives logouts/sessions) when authenticated.
        $userId = auth()->id();
        $cached = [];
        if ($userId) {
            $cached = Cache::get(self::CACHE_READ_PREFIX . $userId, []);
            if (!is_array($cached)) {
                $cached = [];
            }
        }

        // Also read current session IDs so guest or fresh writes are always included.
        $sessionIds = session()->get(self::SESSION_READ_KEY, []);
        if (!is_array($sessionIds)) {
            $sessionIds = [];
        }

        // Merge and deduplicate cache and session read IDs.
        $merged = array_values(array_unique(array_merge($cached, $sessionIds)));
        return $merged;
    }

    /**
     * Save the read notification IDs to both session and cache.
     */
    public function saveReadNotificationIds(array $ids): void
    {
        // Sanitize to unique non-empty IDs and persist in the user's HTTP session.
        $ids = array_values(array_unique(array_filter($ids)));
        session()->put(self::SESSION_READ_KEY, $ids);

        // Persist in application cache for 60 days per user ID so read state survives across logins.
        $userId = auth()->id();
        if ($userId) {
            Cache::put(self::CACHE_READ_PREFIX . $userId, $ids, now()->addDays(60));
        }

        // Clear per-request static cache so subsequent calls in the same request reflect updated read flags.
        static::$requestCache = [];
    }

    /**
     * Mark a specific notification ID as read.
     *
     * Called by NotificationController when clicking or dismissing an individual alert.
     */
    public function markAsRead(string $id): void
    {
        // Append the ID if not already marked read and persist both session and cache stores.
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
        // Default to marking every currently compiled notification as read when no explicit list is passed.
        if ($ids === null) {
            $ids = $this->getAllNotifications()->pluck('id')->all();
        }

        // Union existing read IDs with the newly acknowledged IDs and persist.
        $read = $this->getReadNotificationIds();
        $merged = array_unique(array_merge($read, $ids));
        $this->saveReadNotificationIds($merged);
    }
}