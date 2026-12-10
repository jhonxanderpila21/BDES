<?php

// Declare the controller namespace matching the directory structure app/Http/Controllers
namespace App\Http\Controllers;

// Import Eloquent models queried for executive dashboard KPIs, alerts, and activity logs
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Deployment;
use App\Models\Inspection;
use App\Models\Maintenance;
// Import the chart aggregation service injected into this controller
use App\Services\DashboardChartService;

/**
 * Controller responsible for rendering the main executive dashboard (GET /dashboard -> route('dashboard')).
 * Aggregates asset KPIs, operational attention alerts, role-scoped audit logs, upcoming schedules, and chart datasets.
 */
class DashboardController extends Controller
{
    /**
     * Inject the DashboardChartService using PHP 8 constructor property promotion.
     * Laravel's service container resolves DashboardChartService automatically on controller instantiation.
     */
    public function __construct(private readonly DashboardChartService $charts)
    {
    }

    /**
     * Display the executive dashboard with reconciled metrics and operational attention alerts.
     * Handles GET /dashboard (named route 'dashboard' in routes/web.php) and renders resources/views/dashboard/index.blade.php.
     */
    public function index()
    {
        // Reconciled enterprise KPIs passed to the dashboard summary metric cards
        $stats = [
            // Count every non-deleted asset record in the assets table
            'total_assets'       => Asset::count(),
            // Sum total acquisition cost across all assets, defaulting to 0 if the table is empty or returns null
            'total_value'        => Asset::sum('acquisition_cost') ?? 0,
            // Count assets currently available for deployment
            'available'          => Asset::where('status', 'available')->count(),
            // Count assets currently dispatched on active deployments
            'deployed'           => Asset::where('status', 'deployed')->count(),
            // Count assets currently undergoing maintenance or repair
            'under_maintenance'  => Asset::where('status', 'under_maintenance')->count(),
            // Count assets marked out of service and unusable
            'out_of_service'     => Asset::where('status', 'out_of_service')->count(),
            // Count assets reported as lost
            'lost'               => Asset::where('status', 'lost')->count(),
            // Count assets permanently retired from active inventory
            'retired'            => Asset::where('status', 'retired')->count(),
            // Count scheduled inspections whose inspection_date falls on or before 7 days from now (upcoming/due soon)
            'due_for_inspection' => Inspection::where('status', 'scheduled')
                ->where('inspection_date', '<=', now()->addDays(7))
                ->count(),
            // Count total inspection records across all statuses
            'inspections'        => Inspection::count(),
        ];

        // "Needs Attention" Operational Alerts displayed in the dashboard alert panels
        $attentionItems = [
            // Load active deployments with their asset and returnRecord where the expected return date has already passed
            'overdue_deployments' => Deployment::with(['asset', 'returnRecord'])
                ->where('status', 'active')
                ->whereNotNull('expected_return_date')
                ->where('expected_return_date', '<', now()->toDateString())
                ->get(),

            // Load open maintenance work orders (scheduled, pending, or in_progress) whose scheduled_date is before today
            'overdue_maintenance' => Maintenance::with(['asset', 'assignedUser'])
                ->whereIn('status', ['scheduled', 'pending', 'in_progress'])
                ->whereNotNull('scheduled_date')
                ->where('scheduled_date', '<', now()->toDateString())
                ->get(),

            // Load up to 6 non-retired assets in critical status (out_of_service or lost) or poor physical condition, eager-loading category and location
            'high_risk_assets'    => Asset::with(['category', 'location'])
                ->where(function ($q) {
                    $q->whereIn('status', ['out_of_service', 'lost'])
                      ->orWhere('condition', 'poor');
                })
                ->where('status', '!=', 'retired')
                ->take(6)
                ->get(),
        ];

        // Real Activity Trail from Audit Logs:
        // Administrators view complete audit history; Maintenance/Inventory & Barangay Staff view permitted equipment operational activities only.
        // Retrieve the currently authenticated User model from Laravel's auth guard
        $currentUser = auth()->user();
        // Query latest 20 audit logs with user and polymorphic auditable relations using AuditLog::scopeVisibleTo(), then enforce model-level isVisibleTo() and take the top 6
        $recentAuditLogs = AuditLog::with(['user', 'auditable'])
            ->visibleTo($currentUser)
            ->latest('id')
            ->take(20)
            ->get()
            ->filter(fn (AuditLog $log) => $log->isVisibleTo($currentUser))
            ->take(6)
            ->values();

        // Upcoming inspections: fetch the next 5 scheduled inspections ordered chronologically by inspection_date
        $upcomingInspections = Inspection::with('asset')
            ->whereIn('status', ['scheduled'])
            ->orderBy('inspection_date')
            ->take(5)
            ->get();

        // Maintenance reminders: fetch the next 5 scheduled or pending work orders ordered chronologically by scheduled_date
        $maintenanceReminders = Maintenance::with('asset')
            ->whereIn('status', ['scheduled', 'pending'])
            ->orderBy('scheduled_date')
            ->take(5)
            ->get();

        // Chart data: delegate asset category breakdown calculation to DashboardChartService for Chart.js visualization
        $assetsByCategory = $this->charts->assetsByCategory();

        // Render the dashboard view (resources/views/dashboard/index.blade.php) with all compiled metric and alert datasets
        return view('dashboard.index', compact(
            'stats',
            'attentionItems',
            'recentAuditLogs',
            'upcomingInspections',
            'maintenanceReminders',
            'assetsByCategory'
        ));
    }
}
