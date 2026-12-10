<?php

// Controller namespace for HTTP request handlers.
namespace App\Http\Controllers;

// Eloquent models queried across the Reports Center modules.
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AuditLog;
use App\Models\Deployment;
use App\Models\Inspection;
use App\Models\Maintenance;
use App\Models\MaintenanceSchedule;
// Incoming HTTP request for report type selection and filtering.
use Illuminate\Http\Request;
// Symfony response class used to stream CSV downloads directly to php://output.
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Powers the admin-only Reports Center hub and CSV export downloads.
 * Connected to routes `reports.index` and `reports.export` in routes/web.php
 * and renders resources/views/tracking-and-reporting/reports/index.blade.php.
 */
class ReportController extends Controller
{
    /**
     * Supported standard report types.
     * Returns metadata (title, description, icon) keyed by report slug for tabs and validation.
     */
    public static function reportTypes(): array
    {
        // Map each report identifier to its display title, summary text, and icon name.
        return [
            'inventory' => [
                'title'       => 'Master Asset Inventory',
                'description' => 'Complete list of all barangay disaster assets with location, cost, condition, and status.',
                'icon'        => 'clipboard-list',
            ],
            'readiness' => [
                'title'       => 'Ready-to-Deploy Assets',
                'description' => 'Emergency equipment in good or excellent condition ready for immediate field dispatch.',
                'icon'        => 'check-circle',
            ],
            'deployment_history' => [
                'title'       => 'Deployments & Returns History',
                'description' => 'Active field deployments and returned equipment with return dates and condition ratings.',
                'icon'        => 'truck',
            ],
            'maintenance_overdue' => [
                'title'       => 'Maintenance',
                'description' => 'Scheduled, pending, and in-progress preventive maintenance records.',
                'icon'        => 'wrench',
            ],
            'maintenance_expenses' => [
                'title'       => 'Maintenance Repair Costs',
                'description' => 'Summary of repair expenses, replacement parts used, and completed maintenance costs.',
                'icon'        => 'currency-dollar',
            ],
            'inspections' => [
                'title'       => 'Equipment Inspections',
                'description' => 'Physical inspection findings, pass/fail ratings, and scheduled next inspection dates.',
                'icon'        => 'shield-check',
            ],
            'high_risk' => [
                'title'       => 'Damaged & High-Risk Assets',
                'description' => 'Damaged, lost, or out-of-service equipment requiring urgent repair or replacement.',
                'icon'        => 'exclamation-triangle',
            ],
            'decommissioned' => [
                'title'       => 'Retired & Disposed Assets',
                'description' => 'Assets officially decommissioned or retired from service with authorization records.',
                'icon'        => 'archive',
            ],
            'audit_trail' => [
                'title'       => 'Activity Audit Trail',
                'description' => 'Full activity log of user actions, custody transitions, and system changes.',
                'icon'        => 'fingerprint',
            ],
        ];
    }

    /**
     * Display the Reports Center hub and report previews.
     * Connected to GET /reports (`reports.index`).
     */
    public function index(Request $request)
    {
        // Load supported report definitions for tab rendering and key validation.
        $types = static::reportTypes();
        // Read requested report type, defaulting to 'inventory'.
        $selectedType = $request->get('type', 'inventory');
        // Normalize legacy 'active_deployments' alias to 'deployment_history'.
        if ($selectedType === 'active_deployments') {
            $selectedType = 'deployment_history';
        }
        // Fallback to 'inventory' if an unrecognized report key is supplied.
        if (!array_key_exists($selectedType, $types)) {
            $selectedType = 'inventory';
        }

        // Fetch sorted asset categories for report filter dropdowns.
        $categories = AssetCategory::orderBy('name')->get();
        // Query paginated preview rows (25 per page) for the selected report.
        $data = $this->fetchReportData($selectedType, $request, 25);
        // Compute the 3 top KPI summary cards for the active report type.
        $summary = $this->getReportSummary($selectedType);

        // Render the Reports Center Blade view with report catalog, rows, and summary metrics.
        return view('tracking-and-reporting.reports.index', compact('types', 'selectedType', 'categories', 'data', 'summary'));
    }

    /**
     * Export selected report as CSV.
     * Connected to GET /reports/export (`reports.export`, throttled 60/min).
     */
    public function export(Request $request): StreamedResponse
    {
        // Validate and normalize the requested report type identical to index().
        $types = static::reportTypes();
        $selectedType = $request->get('type', 'inventory');
        if ($selectedType === 'active_deployments') {
            $selectedType = 'deployment_history';
        }
        if (!array_key_exists($selectedType, $types)) {
            $selectedType = 'inventory';
        }

        // Build a timestamped CSV filename specific to the selected report type.
        $filename = 'bdes_report_' . $selectedType . '_' . now()->format('Ymd_His') . '.csv';

        // Stream CSV output directly to the HTTP response to avoid holding large datasets in memory.
        return new StreamedResponse(function () use ($selectedType, $request) {
            // Open PHP's output stream for fputcsv writing.
            $handle = fopen('php://output', 'w');
            fputs($handle, "\xEF\xBB\xBF"); // UTF-8 BOM

            // Write report header and chunked data rows into the stream.
            $this->streamReportCsv($selectedType, $request, $handle);

            // Close the output stream handle when streaming completes.
            fclose($handle);
        }, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * Fetch report rows with eager loading.
     * Uses Controller::filterValues() for multi-select category/status filters on inventory.
     */
    protected function fetchReportData(string $type, Request $request, int $limit = 25)
    {
        // Dispatch query construction based on the validated report slug.
        return match ($type) {
            // Master inventory with optional category_id and status filters.
            'inventory' => Asset::with(['category', 'type', 'location'])
                ->when($cats = $this->filterValues($request, 'category_id'), fn($q) => $q->whereIn('category_id', $cats))
                ->when($statuses = $this->filterValues($request, 'status'), fn($q) => $q->whereIn('status', $statuses))
                ->orderBy('name')
                ->paginate($limit)->withQueryString(),

            // Ready-to-deploy: available assets in excellent or good condition.
            'readiness' => Asset::with(['category', 'location'])
                ->where('status', 'available')
                ->whereIn('condition', ['excellent', 'good'])
                ->orderBy('name')
                ->paginate($limit)->withQueryString(),

            // Deployments and their linked return check-in records.
            'deployment_history', 'active_deployments' => Deployment::with(['asset.category', 'user', 'returnRecord.receivedByUser'])
                ->latest('deployment_date')
                ->paginate($limit)->withQueryString(),

            // Open preventive/corrective maintenance orders.
            'maintenance_overdue' => Maintenance::with(['asset', 'assignedUser'])
                ->whereIn('status', ['scheduled', 'pending', 'in_progress'])
                ->orderBy('scheduled_date')
                ->paginate($limit)->withQueryString(),

            // Completed maintenance orders sorted by completion timestamp.
            'maintenance_expenses' => Maintenance::with(['asset'])
                ->where('status', 'completed')
                ->orderByDesc('completed_at')
                ->paginate($limit)->withQueryString(),

            // Equipment inspection logs sorted newest first.
            'inspections' => Inspection::with(['asset'])
                ->latest('inspection_date')
                ->paginate($limit)->withQueryString(),

            // Damaged or unavailable assets flagged as high risk.
            'high_risk' => Asset::with(['category', 'location'])
                ->where(function ($q) {
                    $q->whereIn('status', ['out_of_service', 'lost'])
                      ->orWhere('condition', 'poor');
                })
                ->orderBy('name')
                ->paginate($limit)->withQueryString(),

            // Retired/decommissioned assets with authorizing user relation.
            'decommissioned' => Asset::with(['category', 'location', 'retiredBy'])
                ->where('status', 'retired')
                ->latest('retirement_date')
                ->paginate($limit)->withQueryString(),

            // Immutable system audit trail logs ordered newest first.
            'audit_trail' => AuditLog::with(['user', 'auditable'])
                ->latest('id')
                ->paginate($limit)->withQueryString(),

            // Fallback empty collection for unknown types.
            default => collect([]),
        };
    }

    /**
     * Stream CSV contents for each report type.
     * Processes models in chunks of 200 to keep memory usage bounded during export.
     */
    protected function streamReportCsv(string $type, Request $request, $handle): void
    {
        // Emit CSV column headers and chunked rows matching the chosen report type.
        switch ($type) {
            case 'inventory':
                // Write master inventory CSV header row.
                fputcsv($handle, ['Asset Code', 'Asset Name', 'Category', 'Location', 'Condition', 'Status', 'Acquisition Cost (PHP)', 'Serial Number', 'Purchase Date']);
                Asset::with(['category', 'location'])->chunk(200, function ($assets) use ($handle) {
                    foreach ($assets as $a) {
                        fputcsv($handle, [
                            $a->code, $a->name, $a->category?->name ?? 'N/A', $a->location?->name ?? 'N/A',
                            ucfirst($a->condition), ucfirst(str_replace('_', ' ', $a->status)),
                            number_format($a->acquisition_cost ?? 0, 2), $a->serial_number ?? 'N/A',
                            $a->purchase_date ? $a->purchase_date->format('Y-m-d') : 'N/A'
                        ]);
                    }
                });
                break;

            case 'readiness':
                // Write ready-to-deploy CSV header row.
                fputcsv($handle, ['Asset Code', 'Asset Name', 'Category', 'Location', 'Condition', 'Status', 'Last Checked']);
                Asset::with(['category', 'location'])->where('status', 'available')->whereIn('condition', ['excellent', 'good'])->chunk(200, function ($assets) use ($handle) {
                    foreach ($assets as $a) {
                        fputcsv($handle, [
                            $a->code, $a->name, $a->category?->name ?? 'N/A', $a->location?->name ?? 'N/A',
                            ucfirst($a->condition), 'Ready for Field Dispatch', $a->updated_at->format('Y-m-d')
                        ]);
                    }
                });
                break;

            case 'deployment_history':
            case 'active_deployments':
                // Write deployment & return history CSV header row.
                fputcsv($handle, ['Asset Code', 'Asset Name', 'Deployed By', 'Responsible / Borrower', 'Destination', 'Purpose', 'Deployment Date', 'Expected Return', 'Status', 'Returned Date', 'Return Condition', 'Received By']);
                Deployment::with(['asset', 'user', 'returnRecord.receivedByUser'])->chunk(200, function ($deps) use ($handle) {
                    foreach ($deps as $d) {
                        $ret = $d->returnRecord;
                        fputcsv($handle, [
                            $d->asset?->code ?? 'N/A',
                            $d->asset?->name ?? 'N/A',
                            $d->user?->name ?? 'N/A',
                            $d->responsible_person ?? 'N/A',
                            $d->location,
                            $d->purpose ?? 'N/A',
                            $d->deployment_date?->format('Y-m-d') ?? 'N/A',
                            $d->expected_return_date?->format('Y-m-d') ?? 'N/A',
                            $d->status === 'deployed' ? 'Active in Field' : ucfirst($d->status),
                            $ret?->return_date?->format('Y-m-d') ?? ($d->status === 'returned' ? 'Returned' : 'In Field'),
                            $ret?->condition ?? 'N/A',
                            $ret?->receivedByUser?->name ?? 'N/A',
                        ]);
                    }
                });
                break;

            case 'maintenance_overdue':
                // Write open maintenance CSV header row.
                fputcsv($handle, ['Maintenance #', 'Asset Code', 'Asset Name', 'Maintenance Type', 'Priority', 'Status', 'Scheduled Date', 'Assigned Technician', 'Est. Cost (PHP)']);
                Maintenance::with(['asset', 'assignedUser'])->whereIn('status', ['scheduled', 'pending', 'in_progress'])->chunk(200, function ($records) use ($handle) {
                    foreach ($records as $m) {
                        fputcsv($handle, [
                            $m->work_order_number ?? ('WO-' . $m->id), $m->asset?->code ?? 'N/A', $m->asset?->name ?? 'N/A',
                            ucfirst(str_replace('_', ' ', $m->type)), ucfirst($m->priority ?? 'medium'),
                            ucfirst(str_replace('_', ' ', $m->status)),
                            $m->scheduled_date?->format('Y-m-d') ?? ($m->started_at?->format('Y-m-d') ?? 'N/A'),
                            $m->assignedUser?->name ?? ($m->technician ?: 'Unassigned'),
                            number_format($m->cost ?? 0, 2),
                        ]);
                    }
                });
                break;

            case 'maintenance_expenses':
                // Write completed maintenance repair cost CSV header row.
                fputcsv($handle, ['Maintenance #', 'Asset Code', 'Asset Name', 'Type', 'Cost (PHP)', 'Parts Used', 'Completed Date', 'Assigned Technician']);
                Maintenance::with(['asset', 'assignedUser'])->where('status', 'completed')->chunk(200, function ($records) use ($handle) {
                    foreach ($records as $m) {
                        fputcsv($handle, [
                            $m->work_order_number ?? ('WO-' . $m->id), $m->asset?->code ?? 'N/A', $m->asset?->name ?? 'N/A',
                            ucfirst(str_replace('_', ' ', $m->type)), number_format($m->cost ?? 0, 2),
                            $m->parts_used ?? 'None',
                            $m->completed_at ? $m->completed_at->format('Y-m-d') : ($m->scheduled_date ? $m->scheduled_date->format('Y-m-d') : 'N/A'),
                            $m->assignedUser?->name ?? ($m->technician ?: 'N/A'),
                        ]);
                    }
                });
                break;

            case 'inspections':
                // Write physical inspections CSV header row.
                fputcsv($handle, ['Asset Code', 'Asset Name', 'Inspector', 'Inspection Date', 'Result', 'Findings', 'Next Due Date']);
                Inspection::with(['asset'])->chunk(200, function ($records) use ($handle) {
                    foreach ($records as $i) {
                        fputcsv($handle, [
                            $i->asset?->code ?? 'N/A', $i->asset?->name ?? 'N/A', $i->inspector,
                            $i->inspection_date?->format('Y-m-d') ?? 'N/A', ucfirst($i->result),
                            $i->findings ?? 'None',
                            $i->next_due_date?->format('Y-m-d') ?? 'N/A',
                        ]);
                    }
                });
                break;

            case 'high_risk':
                // Write damaged/high-risk assets CSV header row.
                fputcsv($handle, ['Asset Code', 'Asset Name', 'Category', 'Location', 'Condition', 'Status', 'Acquisition Cost (PHP)', 'Notes']);
                Asset::with(['category', 'location'])->where(function ($q) {
                    $q->whereIn('status', ['out_of_service', 'lost'])->orWhere('condition', 'poor');
                })->chunk(200, function ($records) use ($handle) {
                    foreach ($records as $a) {
                        fputcsv($handle, [
                            $a->code, $a->name, $a->category?->name ?? 'N/A', $a->location?->name ?? 'N/A',
                            ucfirst($a->condition), ucfirst(str_replace('_', ' ', $a->status)),
                            number_format($a->acquisition_cost ?? 0, 2), $a->notes ?? 'N/A',
                        ]);
                    }
                });
                break;

            case 'decommissioned':
                // Write retired/decommissioned assets CSV header row.
                fputcsv($handle, ['Asset Code', 'Asset Name', 'Category', 'Retirement Date', 'Decommissioning Justification', 'Authorized By', 'Original Cost (PHP)']);
                Asset::with(['category', 'retiredBy'])->where('status', 'retired')->chunk(200, function ($records) use ($handle) {
                    foreach ($records as $a) {
                        fputcsv($handle, [
                            $a->code, $a->name, $a->category?->name ?? 'N/A',
                            $a->retirement_date ? $a->retirement_date->format('Y-m-d') : 'N/A',
                            $a->retirement_reason ?? 'Decommissioned by management',
                            $a->retiredBy?->name ?? 'Authorized Official',
                            number_format($a->acquisition_cost ?? 0, 2),
                        ]);
                    }
                });
                break;

            case 'audit_trail':
                // Write immutable audit trail CSV header row.
                fputcsv($handle, ['Log ID', 'Timestamp', 'User', 'Action', 'Target Type', 'Target Code', 'Description', 'IP Address']);
                AuditLog::with(['user', 'auditable'])->chunk(200, function ($records) use ($handle) {
                    foreach ($records as $l) {
                        fputcsv($handle, [
                            $l->id, $l->created_at->format('Y-m-d H:i:s'), $l->user?->name ?? 'System',
                            strtoupper($l->event), class_basename($l->auditable_type),
                            $l->auditable?->code ?? ('#' . $l->auditable_id),
                            $l->description, $l->ip_address ?? 'N/A',
                        ]);
                    }
                });
                break;
        }
    }

    /**
     * Get 3 highlight summary metrics for the given report type.
     * Returned arrays drive the 3 KPI summary cards in tracking-and-reporting/reports/index.blade.php.
     */
    protected function getReportSummary(string $type): array
    {
        // Compute label, formatted value, FontAwesome icon, theme color, and subtext per report type.
        return match ($type) {
            'inventory' => [
                [
                    'label'   => 'Total Assets',
                    'value'   => number_format(Asset::count()),
                    'icon'    => 'fas fa-boxes-stacked',
                    'color'   => 'blue',
                    'subtext' => 'All registered barangay equipment',
                ],
                [
                    'label'   => 'Total Valuation',
                    'value'   => '₱' . number_format((float) Asset::sum('acquisition_cost'), 2),
                    'icon'    => 'fas fa-peso-sign',
                    'color'   => 'emerald',
                    'subtext' => 'Combined acquisition cost',
                ],
                [
                    'label'   => 'Asset Categories',
                    'value'   => number_format(AssetCategory::count()),
                    'icon'    => 'fas fa-tags',
                    'color'   => 'indigo',
                    'subtext' => 'Distinct classification groups',
                ],
            ],
            'readiness' => [
                [
                    'label'   => 'Ready-to-Deploy Assets',
                    'value'   => number_format(Asset::where('status', 'available')->whereIn('condition', ['excellent', 'good'])->count()),
                    'icon'    => 'fas fa-circle-check',
                    'color'   => 'emerald',
                    'subtext' => 'Available in good / excellent state',
                ],
                [
                    'label'   => 'Available in Storage',
                    'value'   => number_format(Asset::where('status', 'available')->count()),
                    'icon'    => 'fas fa-warehouse',
                    'color'   => 'blue',
                    'subtext' => 'Stationed and ready for assignment',
                ],
                [
                    'label'   => 'Readiness Rate',
                    'value'   => (Asset::count() > 0 ? round((Asset::where('status', 'available')->whereIn('condition', ['excellent', 'good'])->count() / Asset::count()) * 100, 1) : 100) . '%',
                    'icon'    => 'fas fa-gauge-high',
                    'color'   => 'indigo',
                    'subtext' => 'Fleet readiness percentage',
                ],
            ],
            'deployment_history', 'active_deployments' => [
                [
                    'label'   => 'Active Deployments',
                    'value'   => number_format(Deployment::where('status', 'active')->count()),
                    'icon'    => 'fas fa-truck-fast',
                    'color'   => 'amber',
                    'subtext' => 'Assets currently in field operations',
                ],
                [
                    'label'   => 'Returned Equipment',
                    'value'   => number_format(Deployment::where('status', 'returned')->count()),
                    'icon'    => 'fas fa-rotate-left',
                    'color'   => 'emerald',
                    'subtext' => 'Safely returned and checked in',
                ],
                [
                    'label'   => 'Total Deployments',
                    'value'   => number_format(Deployment::count()),
                    'icon'    => 'fas fa-clipboard-list',
                    'color'   => 'blue',
                    'subtext' => 'Lifetime deployment records',
                ],
            ],
            'maintenance_overdue' => [
                [
                    'label'   => 'Open Maintenance',
                    'value'   => number_format(Maintenance::whereIn('status', ['scheduled', 'pending', 'in_progress'])->count()),
                    'icon'    => 'fas fa-wrench',
                    'color'   => 'amber',
                    'subtext' => 'Scheduled, pending, or actively in-service',
                ],
                [
                    'label'   => 'In-Progress Repairs',
                    'value'   => number_format(Maintenance::where('status', 'in_progress')->count()),
                    'icon'    => 'fas fa-screwdriver-wrench',
                    'color'   => 'blue',
                    'subtext' => 'Currently being repaired by staff',
                ],
                [
                    'label'   => 'Completed Restorations',
                    'value'   => number_format(Maintenance::where('status', 'completed')->count()),
                    'icon'    => 'fas fa-circle-check',
                    'color'   => 'emerald',
                    'subtext' => 'Successfully restored to service',
                ],
            ],
            'maintenance_expenses' => [
                [
                    'label'   => 'Total Repair Cost',
                    'value'   => '₱' . number_format((float) Maintenance::where('status', 'completed')->sum('cost'), 2),
                    'icon'    => 'fas fa-peso-sign',
                    'color'   => 'emerald',
                    'subtext' => 'Cumulative completed repair costs',
                ],
                [
                    'label'   => 'Completed Repairs',
                    'value'   => number_format(Maintenance::where('status', 'completed')->count()),
                    'icon'    => 'fas fa-clipboard-check',
                    'color'   => 'blue',
                    'subtext' => 'Finished maintenance',
                ],
                [
                    'label'   => 'Average Cost / Repair',
                    'value'   => '₱' . number_format(Maintenance::where('status', 'completed')->count() > 0 ? ((float) Maintenance::where('status', 'completed')->sum('cost') / Maintenance::where('status', 'completed')->count()) : 0, 2),
                    'icon'    => 'fas fa-calculator',
                    'color'   => 'purple',
                    'subtext' => 'Average per completed order',
                ],
            ],
            'inspections' => [
                [
                    'label'   => 'Total Inspections',
                    'value'   => number_format(Inspection::count()),
                    'icon'    => 'fas fa-clipboard-check',
                    'color'   => 'blue',
                    'subtext' => 'Total equipment checks conducted',
                ],
                [
                    'label'   => 'Passed Inspections',
                    'value'   => number_format(Inspection::where('result', 'passed')->count()),
                    'icon'    => 'fas fa-shield-check',
                    'color'   => 'emerald',
                    'subtext' => 'Verified fit for disaster duty',
                ],
                [
                    'label'   => 'Failed / Flagged',
                    'value'   => number_format(Inspection::where('result', 'failed')->count()),
                    'icon'    => 'fas fa-triangle-exclamation',
                    'color'   => 'rose',
                    'subtext' => 'Flagged for repairs or replacement',
                ],
            ],
            'high_risk' => [
                [
                    'label'   => 'Out of Service / Lost',
                    'value'   => number_format(Asset::whereIn('status', ['out_of_service', 'lost'])->count()),
                    'icon'    => 'fas fa-ban',
                    'color'   => 'rose',
                    'subtext' => 'Unavailable for emergency dispatch',
                ],
                [
                    'label'   => 'Poor Condition Assets',
                    'value'   => number_format(Asset::where('condition', 'poor')->count()),
                    'icon'    => 'fas fa-triangle-exclamation',
                    'color'   => 'amber',
                    'subtext' => 'Critical wear requiring attention',
                ],
                [
                    'label'   => 'Total High-Risk Items',
                    'value'   => number_format(Asset::where(function ($q) {
                        $q->whereIn('status', ['out_of_service', 'lost'])
                          ->orWhere('condition', 'poor');
                    })->count()),
                    'icon'    => 'fas fa-radiation',
                    'color'   => 'purple',
                    'subtext' => 'Requiring urgent administrative action',
                ],
            ],
            'decommissioned' => [
                [
                    'label'   => 'Retired Assets',
                    'value'   => number_format(Asset::where('status', 'retired')->count()),
                    'icon'    => 'fas fa-box-archive',
                    'color'   => 'gray',
                    'subtext' => 'Officially decommissioned assets',
                ],
                [
                    'label'   => 'Disposed Valuation',
                    'value'   => '₱' . number_format((float) Asset::where('status', 'retired')->sum('acquisition_cost'), 2),
                    'icon'    => 'fas fa-peso-sign',
                    'color'   => 'blue',
                    'subtext' => 'Original acquisition value of retired units',
                ],
                [
                    'label'   => 'Disposed This Year',
                    'value'   => number_format(Asset::where('status', 'retired')->whereYear('retirement_date', now()->year)->count()),
                    'icon'    => 'fas fa-calendar-xmark',
                    'color'   => 'amber',
                    'subtext' => 'Decommissioned in ' . now()->year,
                ],
            ],
            'audit_trail' => [
                [
                    'label'   => 'Total Audit Events',
                    'value'   => number_format(AuditLog::count()),
                    'icon'    => 'fas fa-list-check',
                    'color'   => 'blue',
                    'subtext' => 'Immutable system logs recorded',
                ],
                [
                    'label'   => 'Activity Logged Today',
                    'value'   => number_format(AuditLog::whereDate('created_at', today())->count()),
                    'icon'    => 'fas fa-clock',
                    'color'   => 'emerald',
                    'subtext' => 'Events within the last 24 hours',
                ],
                [
                    'label'   => 'Active Audited Users',
                    'value'   => number_format(AuditLog::distinct('user_id')->count('user_id')),
                    'icon'    => 'fas fa-users-gear',
                    'color'   => 'indigo',
                    'subtext' => 'Users who performed recorded actions',
                ],
            ],
            default => [],
        };
    }
}

