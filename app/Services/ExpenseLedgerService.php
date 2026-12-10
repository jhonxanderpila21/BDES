<?php

// Declare the service namespace for financial expense ledger aggregation.
namespace App\Services;

// Import Eloquent models whose costs make up the consolidated BDES expense ledger.
use App\Models\Asset;
use App\Models\AssetAccessory;
use App\Models\Attachment;
use App\Models\Maintenance;
use App\Models\OperationalRequirement;
use App\Models\OperationalRequirementRestock;
// Import Carbon for parsing purchase, restock, and maintenance dates consistently.
use Carbon\Carbon;
// Import LengthAwarePaginator to paginate the unified in-memory ledger collection.
use Illuminate\Pagination\LengthAwarePaginator;
// Import Collection for merging, filtering, sorting, and summarizing heterogeneous cost entries.
use Illuminate\Support\Collection;
// Import Schema facade to guard optional tables (accessories, attachments, restocks) against missing migrations.
use Illuminate\Support\Facades\Schema;

/**
 * Aggregates all equipment, parts, supplies, and maintenance expenditures into a unified ledger.
 *
 * Consumed by ExpenseController (index and export/report endpoints) to filter expenses,
 * calculate KPI totals, and paginate rows for the Expense Ledger UI.
 */
class ExpenseLedgerService
{
    /**
     * Compile all expense sources into a unified, filterable collection.
     *
     * Gathers records from Assets, AssetAccessories, Attachments, OperationalRequirementRestocks,
     * and Maintenances, normalizes them into uniform row objects, and applies caller filters.
     */
    public static function getLedger(array $filters = []): Collection
    {
        // Initialize unified collection holding normalized expense objects from all sources.
        $items = collect();

        // 1. Capital Assets (all existing assets)
        try {
            // Load assets with category and attached financial receipts.
            $assets = Asset::with(['category', 'receipts'])->get();

            // Map each capital asset acquisition into a standardized ledger entry.
            foreach ($assets as $asset) {
                $date = $asset->purchase_date ? Carbon::parse($asset->purchase_date) : $asset->created_at;
                $cost = (float) ($asset->acquisition_cost ?? 0);
                // Push normalized capital asset row linking directly to route('assets.show').
                $items->push((object)[
                    'id'             => 'asset-' . $asset->id,
                    'type'           => 'asset',
                    'category_label' => 'Capital Assets',
                    'item_name'      => $asset->name,
                    'reference'      => $asset->code,
                    'date'           => $date,
                    'formatted_date' => $date ? $date->format('M d, Y') : 'N/A',
                    'quantity'       => 1,
                    'unit_cost'      => $cost,
                    'total_cost'     => $cost,
                    'recorded_by'    => 'Inventory System',
                    'notes'          => $asset->notes ?: ($asset->category?->name ?? 'Disaster Asset'),
                    'receipts'       => $asset->receipts ?? collect(),
                    'receipts_count' => ($asset->receipts ?? collect())->count(),
                    'route'          => route('assets.show', $asset->id),
                ]);
            }
        } catch (\Throwable $e) {}

        // 2. Components & Parts (all existing AssetAccessory records)
        try {
            // Check table existence defensively in case optional module tables are not yet migrated.
            if (Schema::hasTable('asset_accessories')) {
                $accessories = AssetAccessory::with(['asset', 'receipts'])->get();

                // Map each accessory purchase into a component_part ledger entry.
                foreach ($accessories as $acc) {
                    $qty = (int) ($acc->quantity ?? 0);
                    $unitCost = (float) ($acc->unit_cost ?? 0);
                    $total = $unitCost * $qty;
                    $date = $acc->created_at;

                    // Push normalized accessory row linking to route('asset-accessories.index') with search prefilled.
                    $items->push((object)[
                        'id'             => 'accessory-' . $acc->id,
                        'type'           => 'component_part',
                        'category_label' => 'Components & Parts',
                        'item_name'      => $acc->name,
                        'reference'      => 'ACC-' . str_pad($acc->id, 3, '0', STR_PAD_LEFT) . ($acc->asset ? ' (' . $acc->asset->code . ')' : ''),
                        'date'           => $date,
                        'formatted_date' => $date ? $date->format('M d, Y') : 'N/A',
                        'quantity'       => $qty,
                        'unit_cost'      => $unitCost,
                        'total_cost'     => $total,
                        'recorded_by'    => 'Inventory Officer',
                        'notes'          => 'Dedicated component/part for ' . ($acc->asset->name ?? 'general equipment'),
                        'receipts'       => $acc->receipts ?? collect(),
                        'receipts_count' => ($acc->receipts ?? collect())->count(),
                        'route'          => route('asset-accessories.index', ['search' => $acc->name]),
                    ]);
                }
            }
        } catch (\Throwable $e) {}

        // 3. Components & Parts (all existing Attachment records)
        try {
            // Guard query on attachments table presence.
            if (Schema::hasTable('attachments')) {
                $attachments = Attachment::with(['asset', 'receipts'])->get();

                // Map each attachment record into a component_part ledger entry.
                foreach ($attachments as $att) {
                    $qty = (int) ($att->quantity ?? 1);
                    $unitCost = (float) ($att->unit_cost ?? 0);
                    $total = $unitCost * $qty;
                    $date = $att->created_at;

                    // Push normalized attachment row linking to route('attachments.index').
                    $items->push((object)[
                        'id'             => 'attachment-' . $att->id,
                        'type'           => 'component_part',
                        'category_label' => 'Components & Parts',
                        'item_name'      => $att->name,
                        'reference'      => 'ATT-' . str_pad($att->id, 3, '0', STR_PAD_LEFT) . ($att->asset ? ' (' . $att->asset->code . ')' : ''),
                        'date'           => $date,
                        'formatted_date' => $date ? $date->format('M d, Y') : 'N/A',
                        'quantity'       => $qty,
                        'unit_cost'      => $unitCost,
                        'total_cost'     => $total,
                        'recorded_by'    => 'Inventory Officer',
                        'notes'          => $att->description ?: 'Equipment component / part',
                        'receipts'       => $att->receipts ?? collect(),
                        'receipts_count' => ($att->receipts ?? collect())->count(),
                        'route'          => route('attachments.index', ['search' => $att->name]),
                    ]);
                }
            }
        } catch (\Throwable $e) {}

        // 4. Operational Requirements Restocks (all existing operational_requirement_restocks)
        try {
            // Guard query on operational_requirement_restocks table presence.
            if (Schema::hasTable('operational_requirement_restocks')) {
                $restocks = OperationalRequirementRestock::with(['requirement', 'recordedBy', 'receipts'])->get();

                // Map each consumable restock shipment into an operational_requirement ledger entry.
                foreach ($restocks as $restock) {
                    $qty = (int) ($restock->quantity ?? 0);
                    $unitCost = (float) ($restock->unit_cost ?? 0);
                    // Prefer explicitly recorded total_cost when positive; otherwise compute unitCost * qty.
                    $total = (float) (($restock->total_cost ?? 0) > 0 ? $restock->total_cost : ($unitCost * $qty));

                    $date = $restock->restocked_at ? Carbon::parse($restock->restocked_at) : $restock->created_at;

                    // Push normalized restock row linking to route('operational-requirements.index').
                    $items->push((object)[
                        'id'             => 'restock-' . $restock->id,
                        'type'           => 'operational_requirement',
                        'category_label' => 'Operational Supplies',
                        'item_name'      => $restock->requirement?->requirement_type ?? ($restock->requirement?->name ?? 'Supply Refill'),
                        'reference'      => 'REF-' . str_pad($restock->id, 4, '0', STR_PAD_LEFT),
                        'date'           => $date,
                        'formatted_date' => $date ? $date->format('M d, Y') : 'N/A',
                        'quantity'       => $qty,
                        // Back-calculate unit cost from total/qty if unit_cost was omitted on the restock row.
                        'unit_cost'      => $unitCost > 0 ? $unitCost : ($qty > 0 ? ($total / $qty) : 0),
                        'total_cost'     => $total,
                        'recorded_by'    => $restock->recordedBy?->name ?? 'Supplies Custodian',
                        'notes'          => $restock->notes ?: ($restock->supplier ? 'Supplier: ' . $restock->supplier : 'Restock shipment'),
                        'receipts'       => $restock->receipts ?? collect(),
                        'receipts_count' => ($restock->receipts ?? collect())->count(),
                        'route'          => route('operational-requirements.index'),
                    ]);
                }
            }
        } catch (\Throwable $e) {}

        // 5. Maintenance & Repairs (all existing maintenances)
        try {
            // Load maintenance work orders along with asset, assigned technician user, and receipts.
            $maintenances = Maintenance::with(['asset', 'assignedUser', 'receipts'])->get();

            // Map each maintenance record into a maintenance ledger entry.
            foreach ($maintenances as $m) {
                $cost = (float) ($m->cost ?? 0);
                // Prefer completed_at, then scheduled_date, then created_at as the transaction date.
                $date = $m->completed_at ? Carbon::parse($m->completed_at) : ($m->scheduled_date ? Carbon::parse($m->scheduled_date) : $m->created_at);

                // Push normalized maintenance row linking to route('maintenance.index').
                $items->push((object)[
                    'id'             => 'maintenance-' . $m->id,
                    'type'           => 'maintenance',
                    'category_label' => 'Maintenance & Repairs',
                    'item_name'      => ($m->asset ? $m->asset->name . ' - ' : '') . ($m->work_order_number ?: (ucfirst($m->type) . ' Maintenance')),
                    'reference'      => $m->work_order_number ?: ('WO-' . str_pad($m->id, 4, '0', STR_PAD_LEFT) . ($m->asset ? ' (' . $m->asset->code . ')' : '')),
                    'date'           => $date,
                    'formatted_date' => $date ? $date->format('M d, Y') : 'N/A',
                    'quantity'       => 1,
                    'unit_cost'      => $cost,
                    'total_cost'     => $cost,
                    'recorded_by'    => $m->technician ?: ($m->assignedUser?->name ?? 'Maintenance Officer'),
                    'notes'          => $m->notes ?: ($m->parts_used ? 'Parts: ' . $m->parts_used : 'Servicing maintenance'),
                    'receipts'       => $m->receipts ?? collect(),
                    'receipts_count' => ($m->receipts ?? collect())->count(),
                    'route'          => route('maintenance.index', ['search' => $m->work_order_number ?: ($m->asset?->name ?? '')]),
                ]);
            }
        } catch (\Throwable $e) {}

        // Apply filters
        return self::applyFilters($items, $filters);
    }

    /**
     * Filter and sort ledger collection safely.
     */
    protected static function applyFilters(Collection $items, array $filters): Collection
    {
        // 1. Type / Category Filter
        if (!empty($filters['category']) && $filters['category'] !== 'all') {
            // Support either a single category string or an array of selected categories.
            $rawCats = is_array($filters['category']) ? $filters['category'] : [$filters['category']];
            // Normalize category filters to lowercase trimmed non-empty strings excluding 'all'.
            $targets = array_values(array_filter(array_map(fn ($c) => strtolower(trim((string) $c)), $rawCats), fn ($c) => $c !== '' && $c !== 'all'));

            if (!empty($targets)) {
                $items = $items->filter(function ($item) use ($targets) {
                    foreach ($targets as $target) {
                        // Combined filter alias matching both operational supplies and component/part expenses.
                        if ($target === 'supplies_and_parts' && in_array(strtolower($item->type), ['operational_requirement', 'component_part'], true)) {
                            return true;
                        }
                        // Match either the internal type slug or human-readable category_label.
                        if (strtolower($item->type) === $target || strtolower($item->category_label) === $target) {
                            return true;
                        }
                    }
                    return false;
                });
            }
        }

        // 2. Search Filter
        if (!empty($filters['search'])) {
            $search = strtolower(trim($filters['search']));
            // Case-insensitive substring match across name, reference, category, notes, and recorder.
            $items = $items->filter(function ($item) use ($search) {
                return str_contains(strtolower($item->item_name), $search)
                    || str_contains(strtolower($item->reference), $search)
                    || str_contains(strtolower($item->category_label), $search)
                    || str_contains(strtolower((string)$item->notes), $search)
                    || str_contains(strtolower((string)$item->recorded_by), $search);
            });
        }

        // 3. Date Range Filter
        // Safely parse date inputs with tryParse so malformed user strings become null instead of throwing.
        $dateFrom = !empty($filters['date_from']) ? Carbon::tryParse($filters['date_from']) : null;
        $dateTo = !empty($filters['date_to']) ? Carbon::tryParse($filters['date_to']) : null;

        // Auto-fix inverted dates
        if ($dateFrom && $dateTo && $dateFrom->gt($dateTo)) {
            $temp = $dateFrom;
            $dateFrom = $dateTo;
            $dateTo = $temp;
        }

        // Exclude items without dates or earlier than the start-of-day lower bound.
        if ($dateFrom) {
            $dateFromStart = $dateFrom->copy()->startOfDay();
            $items = $items->filter(function ($item) use ($dateFromStart) {
                return $item->date && $item->date->gte($dateFromStart);
            });
        }

        // Exclude items without dates or later than the end-of-day upper bound.
        if ($dateTo) {
            $dateToEnd = $dateTo->copy()->endOfDay();
            $items = $items->filter(function ($item) use ($dateToEnd) {
                return $item->date && $item->date->lte($dateToEnd);
            });
        }

        // 4. Min / Max Amount Filter
        if (isset($filters['min_amount']) && is_numeric($filters['min_amount']) && $filters['min_amount'] >= 0) {
            $min = (float) $filters['min_amount'];
            $items = $items->filter(fn ($item) => $item->total_cost >= $min);
        }

        // Apply upper cost bound when provided as a positive number.
        if (isset($filters['max_amount']) && is_numeric($filters['max_amount']) && $filters['max_amount'] > 0) {
            $max = (float) $filters['max_amount'];
            $items = $items->filter(fn ($item) => $item->total_cost <= $max);
        }

        // 5. Receipts Only Filter
        if (!empty($filters['has_receipts'])) {
            $items = $items->filter(fn ($item) => $item->receipts_count > 0);
        }

        // 6. Sorting
        // Default to ascending date sort unless 'desc' or a specific sort column is requested.
        $sortDir = strtolower($filters['sort_dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
        $sortBy = $filters['sort_by'] ?? 'date';

        if ($sortBy === 'total_cost') {
            $items = $sortDir === 'asc'
                ? $items->sortBy('total_cost')
                : $items->sortByDesc('total_cost');
        } elseif ($sortBy === 'item_name') {
            // Use natural case-insensitive sorting so numbered item names order intuitively.
            $items = $sortDir === 'asc'
                ? $items->sortBy('item_name', SORT_NATURAL | SORT_FLAG_CASE)
                : $items->sortByDesc('item_name', SORT_NATURAL | SORT_FLAG_CASE);
        } else {
            // Sort by Unix timestamp (defaulting missing dates to 0).
            $items = $sortDir === 'asc'
                ? $items->sortBy(fn ($item) => $item->date ? $item->date->timestamp : 0)
                : $items->sortByDesc(fn ($item) => $item->date ? $item->date->timestamp : 0);
        }

        // Re-index collection keys sequentially after filtering and sorting.
        return $items->values();
    }

    /**
     * Compute high-level summary KPIs for the expenses ledger.
     *
     * Called by ExpenseController::index() to populate expense breakdown cards and receipt coverage %.
     */
    public static function getSummaryKpis(Collection $ledger): array
    {
        // Sum total expense amount across the currently filtered ledger collection.
        $totalExpenses = $ledger->sum('total_cost');

        // Break down total spending across the four primary expense categories.
        $byCategory = [
            'assets'       => $ledger->where('type', 'asset')->sum('total_cost'),
            'maintenance'  => $ledger->where('type', 'maintenance')->sum('total_cost'),
            'supplies'     => $ledger->where('type', 'operational_requirement')->sum('total_cost'),
            'accessories'  => $ledger->where('type', 'component_part')->sum('total_cost'),
        ];

        // Count how many ledger entries have at least one attached receipt document.
        $withReceipts = $ledger->where('receipts_count', '>', 0)->count();
        $totalCount = $ledger->count();

        // Return formatted KPI metrics array for ExpenseController and Blade summary widgets.
        return [
            'total_expenses'         => $totalExpenses,
            'assets_total'           => $byCategory['assets'],
            'maintenance_total'      => $byCategory['maintenance'],
            'supplies_total'         => $byCategory['supplies'],
            'accessories_total'      => $byCategory['accessories'],
            'total_count'            => $totalCount,
            'receipts_attached_pct'  => $totalCount > 0 ? round(($withReceipts / $totalCount) * 100) : 0,
            'with_receipts_count'    => $withReceipts,
            'without_receipts_count' => $totalCount - $withReceipts,
        ];
    }

    /**
     * Paginate the ledger collection for presentation.
     *
     * Slices the filtered in-memory collection into a Laravel LengthAwarePaginator for ExpenseController.
     */
    public static function paginate(Collection $items, int $perPage = 15, int $page = 1, array $options = []): LengthAwarePaginator
    {
        // Compute zero-based slice offset for the requested page.
        $offset = ($page - 1) * $perPage;
        // Extract only the items belonging to the current page.
        $sliced = $items->slice($offset, $perPage)->values();

        // Construct and return Laravel's LengthAwarePaginator preserving total item count and options.
        return new LengthAwarePaginator(
            $sliced,
            $items->count(),
            $perPage,
            $page,
            $options
        );
    }
}
