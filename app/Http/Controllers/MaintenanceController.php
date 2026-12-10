<?php

// Declare the controller namespace under App\Http\Controllers
namespace App\Http\Controllers;

// Import models, lifecycle/audit/schedule/receipt services, Request, DB, and Gate facades
use App\Models\Asset;
use App\Models\Inspection;
use App\Models\Maintenance;
use App\Models\MaintenanceSchedule;
use App\Models\User;
use App\Services\AssetLifecycleService;
use App\Services\AuditTrailService;
use App\Services\MaintenanceScheduleService;
use App\Services\ReceiptService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Central controller for the Maintenance & Inspection Hub (routes/web.php: maintenance.*, inspection.*, maintenance-schedules.*).
 * Aggregates work orders, preventive maintenance schedules, inspections, and spare parts inventory into a single tabbed view,
 * and manages work order lifecycle transitions, personnel assignments, verification/completion, and inventory parts deduction/restoration.
 */
class MaintenanceController extends Controller
{
    /**
     * Display the unified Maintenance Hub.
     * Handles GET /maintenance (route 'maintenance.index') and also serves inspection.index and maintenance-schedules.index.
     */
    public function index(Request $request)
    {
        // Resolve the active tab ('logs' or 'inspections'), mapping legacy 'schedules' tab requests to the merged 'logs' view
        $requestedTab = $request->get('tab');
        if ($requestedTab === 'schedules') {
            $activeTab = 'logs';
        } else {
            $activeTab = $request->get('tab', 'logs');
        }
        // Fallback to 'logs' for any unrecognized tab parameter
        if (!in_array($activeTab, ['logs', 'inspections'], true)) {
            $activeTab = 'logs';
        }

        // Dynamically refresh schedule statuses so due/overdue indicators reflect current dates/usage
        $allSchedules = MaintenanceSchedule::all();
        foreach ($allSchedules as $sched) {
            $sched->refreshStatus();
        }

        // High-level KPI metrics displayed in the Maintenance Hub summary cards
        $metrics = [
            'total_schedules'    => MaintenanceSchedule::count(),
            'schedules_due'      => MaintenanceSchedule::whereIn('status', [
                MaintenanceScheduleService::STATUS_DUE,
                MaintenanceScheduleService::STATUS_OVERDUE,
            ])->count(),
            'active_maintenance'    => Maintenance::whereIn('status', ['in_progress', 'scheduled', 'pending'])->count(),
            'completed_maintenance' => Maintenance::where('status', 'completed')->count(),
            'total_inspections'     => Inspection::count(),
            'total_repair_cost'     => Maintenance::sum('cost') ?? 0,
        ];

        // Assets and Users datasets for modal dropdowns and technician/personnel selection
        $assets = Asset::with(['type', 'category'])->orderBy('name')->get();
        $users = User::orderBy('name')->get();

        // 1. Preventive Schedules Data (eager-loading asset type/category and receipts)
        $schedulesQuery = MaintenanceSchedule::with(['asset.type', 'asset.category', 'receipts']);
        // Filter schedules by search text when schedule_search is set or when searching on the 'logs' tab
        if ($request->filled('schedule_search') || ($request->filled('search') && $activeTab === 'logs')) {
            $search = $request->get('schedule_search', $request->search);
            $schedulesQuery->where(function ($q) use ($search) {
                $q->where('maintenance_task', 'like', "%{$search}%")
                  ->orWhere('asset_type', 'like', "%{$search}%")
                  ->orWhereHas('asset', function ($aq) use ($search) {
                      $aq->where('name', 'like', "%{$search}%")
                         ->orWhere('code', 'like', "%{$search}%");
                  });
            });
        }
        // Filter schedules by asset_type and interval_type when specified
        if ($request->filled('asset_type')) {
            $schedulesQuery->where('asset_type', $request->asset_type);
        }
        if ($request->filled('interval_type')) {
            $schedulesQuery->where('interval_type', $request->interval_type);
        }
        // Exclude schedule rows when user filters work orders to non-preventive/non-routine types
        if ($request->filled('type') && !in_array($request->type, ['preventive', 'routine'], true)) {
            $schedulesQuery->whereRaw('1 = 0');
        }
        // Filter schedules by schedule_status or mapped unified status filter
        if ($request->filled('schedule_status')) {
            $schedulesQuery->where('status', $request->schedule_status);
        } elseif ($request->filled('status')) {
            if ($request->status === 'due_overdue') {
                $schedulesQuery->whereIn('status', [
                    MaintenanceScheduleService::STATUS_DUE,
                    MaintenanceScheduleService::STATUS_OVERDUE,
                ]);
            } elseif (in_array($request->status, ['due', 'overdue', 'Monitoring Only', 'Maintenance Due'], true)) {
                $schedulesQuery->where('status', $request->status);
            } elseif (in_array($request->status, ['active', 'completed', 'pending', 'in_progress', 'scheduled'], true)) {
                $schedulesQuery->whereRaw('1 = 0');
            }
        }
        // Paginate standalone schedules list and extract distinct filter options
        $schedules = $schedulesQuery->orderBy('id', 'asc')->paginate(10, ['*'], 'schedules_page')->withQueryString();
        $assetTypes = MaintenanceSchedule::select('asset_type')->distinct()->orderBy('asset_type')->pluck('asset_type');
        $intervalTypes = collect(MaintenanceScheduleService::intervalTypes())->sort()->values()->all();
        $scheduleStatuses = collect(MaintenanceScheduleService::statuses())->sort()->values()->all();

        // 2. Maintenance Logs & Work Orders Tab Data (eager-loading asset, personnel, verification users, inspection, parts, and receipts)
        $maintenancesQuery = Maintenance::with([
            'asset.category',
            'asset.type',
            'assignedUser',
            'assignedPersonnel',
            'confirmedByUser',
            'verifiedByUser',
            'inspection',
            'parts',
            'receipts',
        ]);
        // Search work orders by WO number, technician, notes, parts_used text, structured parts, or linked asset
        if ($request->filled('search') && $activeTab === 'logs') {
            $search = $request->search;
            $maintenancesQuery->where(function ($q) use ($search) {
                $q->where('work_order_number', 'like', "%{$search}%")
                  ->orWhere('technician', 'like', "%{$search}%")
                  ->orWhere('notes', 'like', "%{$search}%")
                  ->orWhere('parts_used', 'like', "%{$search}%")
                  ->orWhereHas('parts', function ($pq) use ($search) {
                      $pq->where('part_name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('asset', function ($aq) use ($search) {
                      $aq->where('name', 'like', "%{$search}%")
                         ->orWhere('code', 'like', "%{$search}%");
                  });
            });
        }
        // Filter work orders by type and priority via Controller::filterValues()
        if ($types = $this->filterValues($request, 'type')) {
            $maintenancesQuery->whereIn('type', $types);
        }
        if ($priorities = $this->filterValues($request, 'priority')) {
            $maintenancesQuery->whereIn('priority', $priorities);
        }
        // Filter work orders by status when on 'logs' tab, expanding 'active' into open work order states
        if (($statuses = $this->filterValues($request, 'status')) && $activeTab === 'logs') {
            $expanded = [];
            foreach ($statuses as $st) {
                if ($st === 'active') {
                    array_push($expanded, 'in_progress', 'scheduled', 'pending');
                } elseif (!in_array($st, ['due_overdue', 'Monitoring Only', 'Maintenance Due', 'Overdue', 'due'], true)) {
                    $expanded[] = $st;
                }
            }
            if (!empty($expanded)) {
                $maintenancesQuery->whereIn('status', array_unique($expanded));
            } else {
                $maintenancesQuery->whereRaw('1 = 0');
            }
        }

        // Record type classification: all, work_orders, schedules
        $recordType = $request->get('record_type', 'all');

        // Merge Work Orders and Schedules into unified collection for the maintenance table
        if ($recordType === 'schedules') {
            $workOrders = collect();
        } else {
            // Tag each work order with record_type='WO' and sort_date timestamp
            $workOrders = $maintenancesQuery->latest('id')->get()->map(function ($m) {
                $m->is_schedule = false;
                $m->record_type = 'WO';
                $m->sort_date = $m->scheduled_date ? \Carbon\Carbon::parse($m->scheduled_date)->timestamp : $m->created_at->timestamp;
                return $m;
            });
        }

        if ($recordType === 'work_orders') {
            $scheduleItems = collect();
        } else {
            // Tag each preventive schedule with record_type='SCHED' and sort_date timestamp
            $scheduleItems = $schedulesQuery->latest('id')->get()->map(function ($s) {
                $s->is_schedule = true;
                $s->record_type = 'SCHED';
                $s->sort_date = $s->next_due_date ? \Carbon\Carbon::parse($s->next_due_date)->timestamp : $s->created_at->timestamp;
                return $s;
            });
        }

        // Merge work orders and schedules chronologically and paginate manually using 'logs_page'
        $mergedCollection = $workOrders->concat($scheduleItems)->sortBy('sort_date')->values();
        $page = (int) $request->get('logs_page', 1);
        $perPage = 10;
        $maintenances = new \Illuminate\Pagination\LengthAwarePaginator(
            $mergedCollection->forPage($page, $perPage)->values(),
            $mergedCollection->count(),
            $perPage,
            $page,
            [
                'path' => route('maintenance.index'),
                'pageName' => 'logs_page',
                'query' => $request->query(),
            ]
        );
        // Static dropdown option arrays for work order filters
        $maintenanceTypes = ['emergency', 'inspection', 'overhaul', 'preventive', 'repair', 'routine'];
        $maintenanceStatuses = ['completed', 'in_progress', 'pending', 'scheduled'];
        $priorityLevels = ['high', 'low', 'medium', 'urgent'];

        // 3. Inspections Tab Data (eager-loading asset taxonomy, linked workOrders, and receipts)
        $inspectionsQuery = Inspection::with(['asset.category', 'asset.type', 'workOrders', 'receipts']);
        // Filter inspections by inspector, findings, or asset name/code
        if ($request->filled('inspection_search') || ($request->filled('search') && $activeTab === 'inspections')) {
            $search = $request->get('inspection_search', $request->search);
            $inspectionsQuery->where(function ($q) use ($search) {
                $q->where('inspector', 'like', "%{$search}%")
                  ->orWhere('findings', 'like', "%{$search}%")
                  ->orWhereHas('asset', function ($aq) use ($search) {
                      $aq->where('name', 'like', "%{$search}%")
                         ->orWhere('code', 'like', "%{$search}%");
                  });
            });
        }
        // Filter inspections by result or status
        if ($results = $this->filterValues($request, 'result')) {
            $inspectionsQuery->whereIn('result', $results);
        }
        if ($inspStatuses = $this->filterValues($request, 'inspection_status')) {
            $inspectionsQuery->whereIn('status', $inspStatuses);
        } elseif (($statuses = $this->filterValues($request, 'status')) && $activeTab === 'inspections') {
            $allowed = array_values(array_intersect($statuses, ['completed', 'scheduled', 'overdue']));
            if (!empty($allowed)) {
                $inspectionsQuery->whereIn('status', $allowed);
            }
        }
        // Paginate inspections using dedicated 'inspections_page' query parameter
        $inspections = $inspectionsQuery->orderBy('id', 'asc')->paginate(10, ['*'], 'inspections_page')->withQueryString();
        $inspectionResults = ['conditional_pass', 'failed', 'passed'];
        $inspectionStatuses = ['completed', 'overdue', 'scheduled'];

        // 4. Spare Parts & Components Inventory for Parts Selector (combining in-stock Attachments and AssetAccessories)
        $invAttachments = \App\Models\Attachment::where('quantity', '>', 0)->orderBy('name')->get()->map(function ($att) {
            return [
                'inventory_key'  => 'attachment:' . $att->id,
                'inventory_type' => 'attachment',
                'inventory_id'   => $att->id,
                'name'           => $att->name,
                'stock'          => $att->quantity,
                'unit'           => 'pcs',
                'unit_cost'      => (float) $att->unit_cost,
            ];
        });

        $invAccessories = \App\Models\AssetAccessory::where('quantity', '>', 0)->orderBy('accessory_name')->get()->map(function ($acc) {
            return [
                'inventory_key'  => 'accessory:' . $acc->id,
                'inventory_type' => 'accessory',
                'inventory_id'   => $acc->id,
                'name'           => $acc->accessory_name,
                'stock'          => $acc->quantity,
                'unit'           => 'pcs',
                'unit_cost'      => (float) $acc->unit_cost,
            ];
        });

        // Merge attachments and accessories into a unified inventory parts list for work order modals
        $inventoryParts = $invAttachments->concat($invAccessories)->values();

        // Render resources/views/asset-operations/maintenance/index.blade.php
        return view('asset-operations.maintenance.index', compact(
            'activeTab',
            'metrics',
            'assets',
            'users',
            'schedules',
            'assetTypes',
            'intervalTypes',
            'scheduleStatuses',
            'maintenances',
            'maintenanceTypes',
            'maintenanceStatuses',
            'priorityLevels',
            'inspections',
            'inspectionResults',
            'inspectionStatuses',
            'recordType',
            'inventoryParts'
        ));
    }

    /**
     * Authorize that the user has permission to modify maintenance records.
     * Rejects unauthenticated users, viewers, and general 'staff' role users with HTTP 403.
     */
    protected function authorizeEditor(Request $request): void
    {
        $user = $request->user();
        if (!$user || $user->isViewer() || $user->hasRole('viewer', 'staff')) {
            abort(403, 'Unauthorized. Maintenance management is restricted for staff members.');
        }
    }

    /**
     * Show form to create a maintenance work order (restricted for staff).
     * Redirects to the modal-driven Maintenance Hub logs tab.
     */
    public function create(Request $request)
    {
        $this->authorizeEditor($request);
        return redirect()->route('maintenance.index', ['tab' => 'logs']);
    }

    /**
     * Display the specified maintenance record details (accessible for staff).
     * Returns full JSON payload for AJAX detail modals or redirects to the logs tab.
     */
    public function show(Request $request, Maintenance $maintenance)
    {
        // Eager-load asset taxonomy, assigned personnel, confirmation/verification users, inspection, parts, and receipts
        $maintenance->load([
            'asset.category',
            'asset.type',
            'assignedUser',
            'assignedPersonnel',
            'confirmedByUser',
            'verifiedByUser',
            'inspection',
            'parts',
            'receipts',
        ]);

        if ($request->wantsJson()) {
            return response()->json($maintenance);
        }

        return redirect()->route('maintenance.index', ['tab' => 'logs']);
    }

    /**
     * Show form to edit a maintenance record (restricted for staff).
     * Redirects to the modal-driven Maintenance Hub logs tab.
     */
    public function edit(Request $request, Maintenance $maintenance)
    {
        $this->authorizeEditor($request);
        return redirect()->route('maintenance.index', ['tab' => 'logs']);
    }

    /**
     * Store a newly created maintenance record / work order.
     * Handles POST /maintenance (route 'maintenance.store').
     */
    public function store(Request $request)
    {
        // Enforce editor permissions and MaintenancePolicy::create() authorization
        $this->authorizeEditor($request);
        Gate::authorize('create', Maintenance::class);

        // Normalize text and cost inputs (strip currency characters and HTML tags)
        $input = $request->all();
        if (isset($input['cost']) && is_string($input['cost'])) {
            $input['cost'] = trim(str_replace([',', 'â‚±', '$', 'PHP', ' '], '', $input['cost']));
            if ($input['cost'] === '') {
                $input['cost'] = null;
            }
        }
        // Strip HTML tags and trim text fields; default technician and assigned_to to current user or first assigned team member
        if (isset($input['technician'])) {
            $input['technician'] = strip_tags(trim($input['technician']));
        }
        if (empty($input['technician'])) {
            $input['technician'] = auth()->user()?->name;
        }
        if (isset($input['parts_used'])) {
            $input['parts_used'] = strip_tags(trim($input['parts_used']));
        }
        if (isset($input['notes'])) {
            $input['notes'] = strip_tags(trim($input['notes']));
        }
        if (empty($input['assigned_to'])) {
            if (!empty($input['assigned_personnel']) && is_array($input['assigned_personnel'])) {
                $input['assigned_to'] = $input['assigned_personnel'][0];
            } else {
                $input['assigned_to'] = auth()->id();
            }
        }
        // Merge sanitized values back into the Request instance
        $request->merge($input);

        // Combine maintenance work order validation rules with ReceiptService attachment rules
        $rules = array_merge([
            'asset_id'             => 'required|exists:assets,id',
            'inspection_id'        => 'nullable|exists:inspections,id',
            'type'                 => 'required|in:routine,preventive,repair,inspection,overhaul,emergency',
            'priority'             => 'nullable|in:low,medium,high,urgent',
            'technician'           => 'nullable|string|max:255',
            'assigned_to'          => 'nullable|exists:users,id',
            'assigned_personnel'   => 'nullable|array',
            'assigned_personnel.*' => 'exists:users,id',
            'confirm_immediately'  => 'nullable|boolean',
            'scheduled_date'       => 'nullable|date',
            'started_at'           => 'nullable|date',
            'estimated_duration'   => 'nullable|string|max:255',
            'cost'                 => 'nullable|numeric|min:0',
            'parts_used'           => 'nullable|string|max:500',
            'notes'                => 'nullable|string',
            'status'               => 'required|in:scheduled,in_progress,completed,pending',
            'parts'                => 'nullable|array',
            'parts.*.inventory_type' => 'nullable|string|in:attachment,accessory,custom',
            'parts.*.inventory_id'   => 'nullable|integer',
            'parts.*.part_name'      => 'nullable|string|max:255',
            'parts.*.quantity'       => 'nullable|integer|min:1',
            'parts.*.unit'           => 'nullable|string|max:50',
            'parts.*.unit_cost'      => 'nullable|numeric|min:0',
        ], ReceiptService::rules());

        // Validate payload with ReceiptService error messages
        $validated = $request->validate($rules, ReceiptService::messages());

        // Default work order priority to 'medium' if omitted
        if (empty($validated['priority'])) {
            $validated['priority'] = 'medium';
        }

        // Automatically timestamp started_at when created directly as 'in_progress'
        if ($validated['status'] === 'in_progress' && empty($validated['started_at'])) {
            $validated['started_at'] = now();
        }

        // Automatically timestamp completed_at (and started_at if missing) when logged as already completed
        if ($validated['status'] === 'completed') {
            $validated['completed_at'] = now();
            if (empty($validated['started_at'])) {
                $validated['started_at'] = !empty($validated['scheduled_date']) ? \Carbon\Carbon::parse($validated['scheduled_date']) : now();
            }
        }

        // Execute work order creation, receipts, personnel sync, parts stock deduction, asset transition, and audit logging atomically
        $maintenance = DB::transaction(function () use ($validated, $request) {
            // Ensure assigned_to falls back to first selected personnel member
            $personnel = $validated['assigned_personnel'] ?? [];
            if (!empty($personnel) && empty($validated['assigned_to'])) {
                $validated['assigned_to'] = $personnel[0];
            }

            // Record confirmation metadata immediately when requested from the creation modal
            if ($request->boolean('confirm_immediately')) {
                $validated['confirmed_at'] = now();
                $validated['confirmed_by'] = auth()->id();
            }

            // Extract relational arrays before mass-assigning onto the Maintenance model
            $partsData = $validated['parts'] ?? [];
            unset($validated['assigned_personnel'], $validated['confirm_immediately'], $validated['parts']);
            
            // Create work order and attach uploaded supporting receipts
            $created = Maintenance::create($validated);
            ReceiptService::attachFromRequest($created, $request);

            // Sync multi-user personnel pivot table
            if (!empty($personnel)) {
                $created->assignedPersonnel()->sync($personnel);
            }

            // Deduct spare parts stock and create MaintenancePart line items if provided
            if (!empty($partsData)) {
                $this->syncMaintenanceParts($created, $partsData);
            }

            // Load target Asset and transition it to 'under_maintenance' if work order started immediately
            $asset = Asset::find($validated['asset_id']);

            if ($asset && $validated['status'] === 'in_progress') {
                if (AssetLifecycleService::canTransition($asset, AssetLifecycleService::STATUS_UNDER_MAINTENANCE)) {
                    AssetLifecycleService::transition($asset, AssetLifecycleService::STATUS_UNDER_MAINTENANCE, "Maintenance [{$created->work_order_number}] started.");
                }
            }

            // Log work order creation in AuditTrailService
            AuditTrailService::log(
                'created',
                $created,
                "Maintenance [{$created->work_order_number}] ({$created->type}) opened for asset [{$asset?->code}].",
                null,
                $created->only(['work_order_number', 'asset_id', 'type', 'priority', 'status', 'cost'])
            );

            return $created;
        });

        // Redirect back to the Maintenance Hub logs tab with work order number confirmation
        return redirect()->route('maintenance.index', ['tab' => 'logs'])
            ->with('success', "Maintenance [{$maintenance->work_order_number}] successfully created!");
    }

    /**
     * Update the specified maintenance record.
     * Handles PUT/PATCH /maintenance/{maintenance} (route 'maintenance.update').
     */
    public function update(Request $request, Maintenance $maintenance)
    {
        // Enforce editor permissions and MaintenancePolicy::update() authorization
        $this->authorizeEditor($request);
        Gate::authorize('update', $maintenance);

        // Normalize text and cost inputs (strip currency characters and HTML tags)
        $input = $request->all();
        if (isset($input['cost']) && is_string($input['cost'])) {
            $input['cost'] = trim(str_replace([',', 'â‚±', '$', 'PHP', ' '], '', $input['cost']));
            if ($input['cost'] === '') {
                $input['cost'] = null;
            }
        }
        // Strip HTML tags and trim text fields before validation
        if (isset($input['technician'])) {
            $input['technician'] = strip_tags(trim($input['technician']));
        }
        if (isset($input['parts_used'])) {
            $input['parts_used'] = strip_tags(trim($input['parts_used']));
        }
        if (isset($input['notes'])) {
            $input['notes'] = strip_tags(trim($input['notes']));
        }
        $request->merge($input);

        // Validate updated work order fields and optional parts array
        $validated = $request->validate([
            'asset_id'             => 'required|exists:assets,id',
            'inspection_id'        => 'nullable|exists:inspections,id',
            'type'                 => 'required|in:routine,preventive,repair,inspection,overhaul,emergency',
            'priority'             => 'nullable|in:low,medium,high,urgent',
            'technician'           => 'nullable|string|max:255',
            'assigned_to'          => 'nullable|exists:users,id',
            'assigned_personnel'   => 'nullable|array',
            'assigned_personnel.*' => 'exists:users,id',
            'scheduled_date'       => 'nullable|date',
            'started_at'           => 'nullable|date',
            'estimated_duration'   => 'nullable|string|max:255',
            'cost'                 => 'nullable|numeric|min:0',
            'parts_used'           => 'nullable|string|max:500',
            'notes'                => 'nullable|string',
            'status'               => 'required|in:scheduled,in_progress,completed,pending',
            'parts'                => 'nullable|array',
            'parts.*.inventory_type' => 'nullable|string|in:attachment,accessory,custom',
            'parts.*.inventory_id'   => 'nullable|integer',
            'parts.*.part_name'      => 'nullable|string|max:255',
            'parts.*.quantity'       => 'nullable|integer|min:1',
            'parts.*.unit'           => 'nullable|string|max:50',
            'parts.*.unit_cost'      => 'nullable|numeric|min:0',
        ]);

        // Default priority and auto-populate started_at/completed_at timestamps on state transitions
        if (empty($validated['priority'])) {
            $validated['priority'] = 'medium';
        }

        if ($validated['status'] === 'in_progress' && empty($maintenance->started_at) && empty($validated['started_at'])) {
            $validated['started_at'] = now();
        }

        if ($validated['status'] === 'completed' && empty($maintenance->completed_at)) {
            $validated['completed_at'] = now();
        }

        // Persist updated work order, sync personnel & parts inventory, transition asset status, and log audit diff atomically
        DB::transaction(function () use ($validated, $maintenance, $request) {
            // Sync assigned personnel pivot only when the field was included in the request
            $personnel = $validated['assigned_personnel'] ?? null;
            if ($request->has('assigned_personnel')) {
                $maintenance->assignedPersonnel()->sync($personnel ?? []);
                if (!empty($personnel) && empty($validated['assigned_to'])) {
                    $validated['assigned_to'] = $personnel[0];
                }
            }
            unset($validated['assigned_personnel']);

            // Extract parts payload prior to updating Maintenance columns
            $partsData = $validated['parts'] ?? null;
            unset($validated['parts']);

            // Snapshot old values for audit trail diffing, then update Maintenance
            $oldValues = $maintenance->only(['type', 'priority', 'technician', 'assigned_to', 'status', 'cost', 'parts_used']);
            $maintenance->update($validated);

            // Re-sync spare parts and adjust inventory stock when parts input is present
            if ($request->has('parts')) {
                $this->syncMaintenanceParts($maintenance, $partsData ?? []);
            }

            $newValues = $maintenance->only(['type', 'priority', 'technician', 'assigned_to', 'status', 'cost', 'parts_used']);

            // Synchronize the linked Asset's lifecycle status when work order enters in_progress or completes
            $asset = Asset::find($validated['asset_id']);
            if ($asset) {
                if ($validated['status'] === 'in_progress' && $asset->status !== AssetLifecycleService::STATUS_UNDER_MAINTENANCE) {
                    if (AssetLifecycleService::canTransition($asset, AssetLifecycleService::STATUS_UNDER_MAINTENANCE)) {
                        AssetLifecycleService::transition($asset, AssetLifecycleService::STATUS_UNDER_MAINTENANCE, "Maintenance [{$maintenance->work_order_number}] in progress.");
                    }
                } elseif ($validated['status'] === 'completed' && $asset->status === AssetLifecycleService::STATUS_UNDER_MAINTENANCE) {
                    // Only return asset to 'available' if no other active in_progress work orders remain for it
                    $hasOther = Maintenance::where('asset_id', $asset->id)
                        ->where('id', '!=', $maintenance->id)
                        ->where('status', 'in_progress')
                        ->exists();

                    if (!$hasOther && AssetLifecycleService::canTransition($asset, AssetLifecycleService::STATUS_AVAILABLE)) {
                        AssetLifecycleService::transition($asset, AssetLifecycleService::STATUS_AVAILABLE, "Maintenance [{$maintenance->work_order_number}] completed.");
                    }
                }
            }

            // Record updated fields in AuditTrailService
            AuditTrailService::log(
                'updated',
                $maintenance,
                "Maintenance [{$maintenance->work_order_number}] updated.",
                $oldValues,
                $newValues
            );
        });

        // Redirect back to logs tab with confirmation banner
        return redirect()->route('maintenance.index', ['tab' => 'logs'])
            ->with('success', "Maintenance [{$maintenance->work_order_number}] successfully updated!");
    }

    /**
     * Mark a maintenance work order as completed with operational condition verification.
     * Handles POST /maintenance/{maintenance}/complete (route 'maintenance.complete').
     */
    public function complete(Request $request, Maintenance $maintenance)
    {
        // Enforce editor permissions and MaintenancePolicy::complete() authorization
        $this->authorizeEditor($request);
        Gate::authorize('complete', $maintenance);

        // Sanitize cost string, parts_used, notes, and verification_notes before validation
        $input = $request->all();
        if (isset($input['cost']) && is_string($input['cost'])) {
            $input['cost'] = trim(str_replace([',', 'â‚±', '$', 'PHP', ' '], '', $input['cost']));
            if ($input['cost'] === '') {
                $input['cost'] = null;
            }
        }
        // Strip HTML tags from text fields and merge sanitized inputs back into Request
        if (isset($input['parts_used'])) {
            $input['parts_used'] = strip_tags(trim($input['parts_used']));
        }
        if (isset($input['notes'])) {
            $input['notes'] = strip_tags(trim($input['notes']));
        }
        if (isset($input['verification_notes'])) {
            $input['verification_notes'] = strip_tags(trim($input['verification_notes']));
        }
        $request->merge($input);

        // Combine completion verification rules (final_condition, final_status, parts, costs) with ReceiptService rules
        $rules = array_merge([
            'cost'               => 'nullable|numeric|min:0',
            'parts_used'         => 'nullable|string|max:500',
            'notes'              => 'nullable|string',
            'final_condition'    => 'nullable|in:excellent,good,fair,poor',
            'final_status'       => 'nullable|in:available,under_maintenance,out_of_service,retired',
            'verified_by'        => 'nullable|exists:users,id',
            'verification_notes' => 'nullable|string|max:1000',
            'parts'              => 'nullable|array',
            'parts.*.inventory_type' => 'nullable|string|in:attachment,accessory,custom',
            'parts.*.inventory_id'   => 'nullable|integer',
            'parts.*.part_name'      => 'nullable|string|max:255',
            'parts.*.quantity'       => 'nullable|integer|min:1',
            'parts.*.unit'           => 'nullable|string|max:50',
            'parts.*.unit_cost'      => 'nullable|numeric|min:0',
        ], ReceiptService::rules());

        $validated = $request->validate($rules, ReceiptService::messages());

        // Atomically finalize work order, sync parts & receipts, verify asset condition/status, and log completion audit
        DB::transaction(function () use ($maintenance, $validated, $request) {
            // Default post-repair condition to 'good', target status to 'available', and verifier to current user
            $finalCondition = $validated['final_condition'] ?? 'good';
            $finalStatus = $validated['final_status'] ?? AssetLifecycleService::STATUS_AVAILABLE;
            $verifiedBy = !empty($validated['verified_by']) ? $validated['verified_by'] : auth()->id();
            $verificationNotes = $validated['verification_notes'] ?? null;

            $updateData = [
                'status'             => 'completed',
                'completed_at'       => now(),
                'final_condition'    => $finalCondition,
                'verified_by'        => $verifiedBy,
                'verification_notes' => $verificationNotes,
            ];

            // Backfill started_at from scheduled_date or now if the work order was completed directly
            if (empty($maintenance->started_at)) {
                $updateData['started_at'] = $maintenance->scheduled_date ? \Carbon\Carbon::parse($maintenance->scheduled_date) : now();
            }

            // Apply optional cost, parts summary, and append completion notes to existing notes
            if (isset($validated['cost']) && $validated['cost'] !== null) {
                $updateData['cost'] = $validated['cost'];
            }
            if (!empty($validated['parts_used'])) {
                $updateData['parts_used'] = $validated['parts_used'];
            }
            if (!empty($validated['notes'])) {
                $updateData['notes'] = $maintenance->notes ? ($maintenance->notes . "\n[Completion Notes]: " . $validated['notes']) : $validated['notes'];
            }

            $maintenance->update($updateData);

            // Process parts if provided and deduct from Attachment/AssetAccessory stock
            if (!empty($validated['parts'])) {
                $this->syncMaintenanceParts($maintenance, $validated['parts']);
            }

            // Attach uploaded proof-of-repair receipts via ReceiptService
            ReceiptService::attachFromRequest($maintenance, $request);

            // Requirements 6 & 8: Verify actual operational condition and set status accordingly
            $asset = $maintenance->asset;
            if ($asset) {
                $asset->condition = $finalCondition;
                $asset->save();

                if ($asset->status !== $finalStatus) {
                    if (AssetLifecycleService::canTransition($asset, $finalStatus)) {
                        AssetLifecycleService::transition(
                            $asset,
                            $finalStatus,
                            "Maintenance [{$maintenance->work_order_number}] completed. Condition verified as '{$finalCondition}'. Status set to '" . (AssetLifecycleService::statuses()[$finalStatus] ?? $finalStatus) . "'." . ($verificationNotes ? " Notes: {$verificationNotes}" : "")
                        );
                    } else {
                        $asset->status = $finalStatus;
                        $asset->save();
                    }
                }
            }

            // Log verification and completion metrics to AuditTrailService

            AuditTrailService::log(
                'status_changed',
                $maintenance,
                "Maintenance [{$maintenance->work_order_number}] verified and completed. Final Condition: {$finalCondition}, Status: {$finalStatus}, Cost: ₱" . number_format($maintenance->cost ?? 0, 2),
                ['status' => 'in_progress'],
                [
                    'status' => 'completed',
                    'completed_at' => $maintenance->completed_at,
                    'final_condition' => $finalCondition,
                    'final_status' => $finalStatus,
                    'verified_by' => $verifiedBy,
                ]
            );
        });

        // Redirect back to the Maintenance Hub logs tab after successful completion
        return redirect()->route('maintenance.index', ['tab' => 'logs'])
            ->with('success', "Maintenance [{$maintenance->work_order_number}] verified and successfully completed!");
    }

    /**
     * Remove the specified maintenance record.
     * Handles DELETE /maintenance/{maintenance} (route 'maintenance.destroy'), restoring consumed parts stock and asset status if needed.
     */
    public function destroy(Request $request, Maintenance $maintenance)
    {
        // Enforce editor permissions and MaintenancePolicy::delete() authorization
        $this->authorizeEditor($request);
        Gate::authorize('delete', $maintenance);

        // Execute stock restoration, audit logging, deletion, and asset status release atomically
        DB::transaction(function () use ($maintenance) {
            $asset = $maintenance->asset;
            $status = $maintenance->status;
            $woNumber = $maintenance->work_order_number;

            // Restore parts stock to inventory before deletion
            foreach ($maintenance->parts as $part) {
                $this->adjustInventoryStock($part->inventory_type, $part->inventory_id, $part->quantity, 'restore');
            }

            // Record deletion in AuditTrailService and soft-delete/delete the work order
            AuditTrailService::log('deleted', $maintenance, "Maintenance [{$woNumber}] deleted.");
            $maintenance->delete();

            // Release the asset back to 'available' if this was its only active in-progress work order
            if ($status === 'in_progress' && $asset && $asset->status === AssetLifecycleService::STATUS_UNDER_MAINTENANCE) {
                $hasOther = Maintenance::where('asset_id', $asset->id)->where('status', 'in_progress')->exists();
                if (!$hasOther && AssetLifecycleService::canTransition($asset, AssetLifecycleService::STATUS_AVAILABLE)) {
                    AssetLifecycleService::transition($asset, AssetLifecycleService::STATUS_AVAILABLE, "Active maintenance [{$woNumber}] was deleted.");
                }
            }
        });

        // Redirect back to logs tab with deletion confirmation
        return redirect()->route('maintenance.index', ['tab' => 'logs'])
            ->with('success', 'Maintenance record successfully deleted!');
    }

    /**
     * Synchronize parts & materials consumed on a work order and update inventory stock.
     * Restores previously linked parts stock first, then creates updated MaintenancePart rows and deducts inventory.
     */
    protected function syncMaintenanceParts(Maintenance $maintenance, array $partsData): void
    {
        // 1. Restore previous parts stock before re-applying the new parts list
        foreach ($maintenance->parts as $oldPart) {
            $this->adjustInventoryStock($oldPart->inventory_type, $oldPart->inventory_id, $oldPart->quantity, 'restore');
            $oldPart->delete();
        }

        // Accumulate human-readable summary strings and total parts cost
        $summaryList = [];
        $totalPartsCost = 0;

        // 2. Add new parts
        foreach ($partsData as $item) {
            // Skip blank placeholder rows with neither a name nor an inventory reference
            if (empty($item['part_name']) && empty($item['inventory_id'])) {
                continue;
            }

            $invType = $item['inventory_type'] ?? null;
            $invId = !empty($item['inventory_id']) ? (int) $item['inventory_id'] : null;
            $qty = max(1, (int) ($item['quantity'] ?? 1));
            $unit = !empty($item['unit']) ? trim($item['unit']) : 'pcs';
            $unitCost = (float) ($item['unit_cost'] ?? 0);
            $partName = trim($item['part_name'] ?? '');

            // Resolve part name and default unit cost from Attachment or AssetAccessory inventory when linked by ID
            if (empty($partName) && $invId) {
                if ($invType === 'attachment') {
                    $inv = \App\Models\Attachment::find($invId);
                    $partName = $inv?->name ?? 'Attachment #' . $invId;
                    if ($unitCost == 0 && $inv) $unitCost = (float) $inv->unit_cost;
                } elseif ($invType === 'accessory') {
                    $inv = \App\Models\AssetAccessory::find($invId);
                    $partName = $inv?->accessory_name ?? 'Accessory #' . $invId;
                    if ($unitCost == 0 && $inv) $unitCost = (float) $inv->unit_cost;
                }
            }

            if (empty($partName)) {
                continue;
            }

            // Calculate line-item total cost and add to work order parts cost subtotal
            $itemTotalCost = round($qty * $unitCost, 2);
            $totalPartsCost += $itemTotalCost;

            // Deduct consumed quantity from Attachment or AssetAccessory stock when backed by inventory
            if ($invId && in_array($invType, ['attachment', 'accessory'], true)) {
                $this->adjustInventoryStock($invType, $invId, $qty, 'deduct');
            }

            // Persist the MaintenancePart line item linked to this work order
            $maintenance->parts()->create([
                'inventory_type' => $invType,
                'inventory_id'   => $invId,
                'part_name'      => $partName,
                'quantity'       => $qty,
                'unit'           => $unit,
                'unit_cost'      => $unitCost,
                'total_cost'     => $itemTotalCost,
            ]);

            // Format summary label for the work order's parts_used display column

            $summaryList[] = "{$qty}x {$partName}" . ($unitCost > 0 ? " (â‚±" . number_format($itemTotalCost, 2) . ")" : "");
        }

        // Update work order's parts_used summary and backfill cost from parts total if cost was unset or zero
        if (!empty($summaryList)) {
            $maintenance->parts_used = implode(', ', $summaryList);
            if (empty($maintenance->cost) || $maintenance->cost == 0) {
                $maintenance->cost = $totalPartsCost;
            }
            $maintenance->save();
        }
    }

    /**
     * Adjust stock quantity on Attachment or AssetAccessory inventory.
     * Supports 'deduct' (clamped at 0) and 'restore' directions, keeping AssetAccessory status synchronized.
     */
    protected function adjustInventoryStock(?string $type, ?int $id, int $quantity, string $direction): void
    {
        // Skip custom/non-inventory parts lacking a valid type or ID
        if (!$id || !$type) {
            return;
        }

        if ($type === 'attachment') {
            $attachment = \App\Models\Attachment::find($id);
            if ($attachment) {
                if ($direction === 'deduct') {
                    $attachment->quantity = max(0, $attachment->quantity - $quantity);
                } else {
                    $attachment->quantity += $quantity;
                }
                $attachment->save();
            }
        } elseif ($type === 'accessory') {
            $accessory = \App\Models\AssetAccessory::find($id);
            if ($accessory) {
                if ($direction === 'deduct') {
                    $accessory->quantity = max(0, $accessory->quantity - $quantity);
                } else {
                    $accessory->quantity += $quantity;
                }
                // Recompute accessory availability status (e.g. In Stock / Low Stock / Out of Stock) via AssetAccessoryService
                $accessory->status = \App\Services\AssetAccessoryService::deriveStatus($accessory->quantity);
                $accessory->save();
            }
        }
    }

    /**
     * Confirm a maintenance work order and assign/update personnel.
     * Handles POST /maintenance/{maintenance}/confirm (route 'maintenance.confirm').
     */
    public function confirmMaintenance(Request $request, Maintenance $maintenance)
    {
        // Enforce editor permissions
        $this->authorizeEditor($request);

        // Validate optional personnel array and confirmation notes
        $validated = $request->validate([
            'personnel'   => ['nullable', 'array'],
            'personnel.*' => ['exists:users,id'],
            'notes'       => ['nullable', 'string', 'max:1000'],
        ]);

        // Stamp confirmation metadata, sync personnel pivot, and record audit entry atomically
        DB::transaction(function () use ($maintenance, $validated, $request) {
            $personnel = $validated['personnel'] ?? [];
            $maintenance->confirmed_at = now();
            $maintenance->confirmed_by = auth()->id();

            // Set primary assigned_to to the first selected technician when provided
            if (!empty($personnel)) {
                $maintenance->assigned_to = $personnel[0];
            }
            $maintenance->save();

            // Sync personnel pivot table if personnel field was submitted
            if ($request->has('personnel')) {
                $maintenance->assignedPersonnel()->sync($personnel);
            }

            // Build human-readable audit log description listing assigned personnel names and optional notes
            $personnelNames = !empty($personnel)
                ? User::whereIn('id', $personnel)->pluck('name')->implode(', ')
                : 'None';

            $notesText = "Maintenance [{$maintenance->work_order_number}] confirmed by " . auth()->user()->name . ". Assigned personnel: " . $personnelNames;
            if (!empty($validated['notes'])) {
                $notesText .= ". Notes: " . $validated['notes'];
            }

            AuditTrailService::log(
                'confirmed',
                $maintenance,
                $notesText,
                ['confirmed_at' => null],
                ['confirmed_at' => $maintenance->confirmed_at, 'confirmed_by' => auth()->id()]
            );
        });

        // Redirect back to the referring page with confirmation banner
        return redirect()->back()->with('success', "Maintenance [{$maintenance->work_order_number}] confirmed and personnel assigned successfully.");
    }

    /**
     * Assign or update personnel assigned to work on the maintenance work order.
     * Handles POST /maintenance/{maintenance}/assign-personnel (route 'maintenance.assign-personnel').
     */
    public function assignPersonnel(Request $request, Maintenance $maintenance)
    {
        // Enforce editor permissions
        $this->authorizeEditor($request);

        // Validate personnel user IDs and optional assignment notes
        $validated = $request->validate([
            'personnel'   => ['nullable', 'array'],
            'personnel.*' => ['exists:users,id'],
            'notes'       => ['nullable', 'string', 'max:1000'],
        ]);

        $personnel = $validated['personnel'] ?? [];

        // Atomically sync assigned personnel pivot, update primary assigned_to, and log the change
        DB::transaction(function () use ($maintenance, $personnel, $validated) {
            $maintenance->assignedPersonnel()->sync($personnel);
            if (!empty($personnel)) {
                $maintenance->assigned_to = $personnel[0];
                $maintenance->save();
            }

            $personnelNames = !empty($personnel)
                ? User::whereIn('id', $personnel)->pluck('name')->implode(', ')
                : 'None';

            AuditTrailService::log(
                'personnel_assigned',
                $maintenance,
                "Assigned personnel updated for Maintenance [{$maintenance->work_order_number}]: {$personnelNames}" . (!empty($validated['notes']) ? " - Notes: {$validated['notes']}" : "")
            );
        });

        // Redirect back with confirmation flash message
        return redirect()->back()->with('success', "Personnel assigned to Maintenance [{$maintenance->work_order_number}] successfully updated.");
    }
}
