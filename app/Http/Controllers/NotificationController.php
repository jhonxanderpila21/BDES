<?php

// Declare the controller namespace under App\Http\Controllers
namespace App\Http\Controllers;

// Import NotificationService which compiles and tracks read/unread operational alerts across modules
use App\Services\NotificationService;
// Import Laravel HTTP response, request, paginator, and view return type classes
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

/**
 * Controller for the Notifications & Equipment Updates Center (routes/web.php: notifications.*).
 * Handles listing, category filtering, marking individual/all notifications as read, and deep-linking to target records.
 */
class NotificationController extends Controller
{
    /**
     * Inject NotificationService via constructor property promotion for all notification actions.
     */
    public function __construct(
        protected NotificationService $notificationService
    ) {}

    /**
     * Display the dedicated Notifications & Equipment Updates Center page.
     * Handles GET /notifications (route 'notifications.index') and renders resources/views/notifications/index.blade.php.
     */
    public function index(Request $request): View
    {
        // Read the selected category filter from the query string, defaulting to 'all'
        $category = $request->query('category', 'all');
        // Fetch the complete list of notifications for the current user from NotificationService
        $allNotifications = $this->notificationService->getAllNotifications();
        // Filter the notifications collection by 'unread' flag, specific module category, or return all items
        $filteredNotifications = ($category && $category !== 'all')
            ? ($category === 'unread'
                ? $allNotifications->where('is_read', false)->values()
                : $allNotifications->where('category', $category)->values())
            : $allNotifications;

        // Configure manual collection pagination (10 notifications per page)
        $perPage = 10;
        // Resolve the active page index from the 'page' query parameter
        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        // Slice the filtered collection for the current page
        $currentItems = $filteredNotifications->forPage($currentPage, $perPage)->values();

        // Build a LengthAwarePaginator instance preserving the URL path and active query parameters (such as category)
        $paginatedNotifications = new LengthAwarePaginator(
            $currentItems,
            $filteredNotifications->count(),
            $perPage,
            $currentPage,
            [
                'path'  => $request->url(),
                'query' => $request->query(),
            ]
        );

        // Compute per-category badge counts from the unfiltered notification list for the filter tabs
        $counts = [
            'all'            => $allNotifications->count(),
            'unread'         => $allNotifications->where('is_read', false)->count(),
            'equipment'      => $allNotifications->where('category', 'equipment')->count(),
            'deployment'     => $allNotifications->where('category', 'deployment')->count(),
            'maintenance'    => $allNotifications->where('category', 'maintenance')->count(),
            'inspection'     => $allNotifications->where('category', 'inspection')->count(),
            'reported_asset' => $allNotifications->where('category', 'reported_asset')->count(),
        ];

        // Render resources/views/notifications/index.blade.php with paginated alerts, active tab, and category counts
        return view('notifications.index', [
            'notifications'  => $paginatedNotifications,
            'activeCategory' => $category,
            'counts'         => $counts,
        ]);
    }

    /**
     * Mark a single notification as read (supports both AJAX and form submit).
     * Handles POST /notifications/mark-read (route 'notifications.mark-read').
     */
    public function markAsRead(Request $request): JsonResponse|RedirectResponse
    {
        // Validate that a string notification identifier was submitted
        $validated = $request->validate([
            'id' => 'required|string',
        ]);

        // Persist the read state for this notification ID via NotificationService
        $this->notificationService->markAsRead($validated['id']);
        // Refresh recent notification summary to obtain the updated unread badge count
        $recent = $this->notificationService->getRecentNotifications();

        // When invoked via header bell dropdown AJAX/fetch, return JSON with the updated unread count
        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'id' => $validated['id'],
                'unread_count' => $recent['unread_count'],
            ]);
        }

        // For standard HTML form submissions, redirect back with a confirmation flash message
        return redirect()->back()->with('success', 'Notification marked as read.');
    }

    /**
     * Mark all notifications as read (supports both AJAX and form submit).
     * Handles POST /notifications/mark-all-read (route 'notifications.mark-all-read').
     */
    public function markAllAsRead(Request $request): JsonResponse|RedirectResponse
    {
        // Optionally accept an explicit array of notification IDs to mark read (e.g., visible items)
        $ids = $request->input('ids');
        if (is_array($ids)) {
            // Mark only the provided notification IDs as read
            $this->notificationService->markAllAsRead($ids);
        } else {
            // Mark all notifications for the user as read
            $this->notificationService->markAllAsRead();
        }

        // Return JSON with unread_count=0 when requested via AJAX/fetch
        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'unread_count' => 0,
            ]);
        }

        // Redirect back with a flash banner for non-AJAX form submissions
        return redirect()->back()->with('success', 'All notifications have been marked as read.');
    }

    /**
     * Mark a specific notification as read and redirect directly to its target record.
     * Handles GET /notifications/{id}/view (route 'notifications.view-record').
     */
    public function viewRecord(string $id): RedirectResponse
    {
        // Mark the clicked notification as read before navigating away
        $this->notificationService->markAsRead($id);

        // Look up the notification item by ID to obtain its target module URL
        $notification = $this->notificationService->getAllNotifications()->firstWhere('id', $id);

        // Redirect directly to the linked module record (e.g., asset, deployment, or maintenance page) if available
        if ($notification && !empty($notification['url'])) {
            return redirect()->to($notification['url']);
        }

        // Fall back to the main dashboard route if the notification or target URL is no longer found
        return redirect()->route('dashboard');
    }
}
