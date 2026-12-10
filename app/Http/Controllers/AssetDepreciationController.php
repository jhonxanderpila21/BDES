<?php

// Declare the root HTTP controllers namespace used by routes/web.php.
namespace App\Http\Controllers;

// Import Asset model (app/Models/Asset.php) which computes depreciation accessors (book value, annual/monthly/accumulated depreciation).
use App\Models\Asset;
// Import AssetCategory model (app/Models/AssetCategory.php) to populate the category filter dropdown.
use App\Models\AssetCategory;
// Import Request to read search, filter, sort view, and parameter update inputs.
use Illuminate\Http\Request;
// Import StreamedResponse for streaming large CSV depreciation schedules without buffering in memory.
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Manages straight-line depreciation schedules and book value reporting for capitalized PPE assets.
 * Connected to `financials.depreciation*` routes in routes/web.php, PhilippineAccountingStandardService, and resources/views/asset-financials/depreciation.blade.php.
 */
class AssetDepreciationController extends Controller
{
    /**
     * Display a listing of assets with depreciation schedules and book values.
     * Invoked by GET /financials/depreciation (`financials.depreciation` in routes/web.php).
     */
    public function index(Request $request)
    {
        // Retrieve the COA capitalization threshold (₱50,000.00) from PhilippineAccountingStandardService.
        $threshold = \App\Services\PhilippineAccountingStandardService::CAPITALIZATION_THRESHOLD;

        // Backfill demo fully-depreciated purchase dates/notes for FH-003 if it still has a newer date.
        Asset::where('code', 'FH-003')->whereDate('purchase_date', '>', '2021-01-01')->update([
            'purchase_date' => '2020-05-10',
            'salvage_notes' => '3 rolls of 2½-inch fire hoses (Tanker) — reached end of 5-year lifespan (fully depreciated to 20% salvage value).',
        ]);
        // Backfill demo fully-depreciated purchase date/notes for GEN-001 if it still has a newer date.
        Asset::where('code', 'GEN-001')->whereDate('purchase_date', '>', '2020-01-01')->update([
            'purchase_date' => '2019-05-10',
            'salvage_notes' => 'Fire station standby 5kVA generator — reached end of 7-year lifespan (fully depreciated to 20% salvage value).',
        ]);

        // Query capitalized PPE assets (acquisition cost >= threshold) with eager-loaded category and location relations.
        $query = Asset::with(['category', 'location'])
            ->whereNotNull('acquisition_cost')
            ->where('acquisition_cost', '>=', $threshold);

        // Search by asset name, SKU code, or serial number when a search query is provided.
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%")
                  ->orWhere('serial_number', 'like', "%{$search}%");
            });
        }

        // Category filter using base Controller::filterValues() to accept single or multi-select category IDs.
        if ($categoryIds = $this->filterValues($request, 'category_id')) {
            $query->whereIn('category_id', $categoryIds);
        }

        // Status filter using base Controller::filterValues() for one or more lifecycle statuses.
        if ($statuses = $this->filterValues($request, 'status')) {
            $query->whereIn('status', $statuses);
        }

        // Read the requested sort view mode, defaulting to 'purchase_cost'.
        $view = $request->input('view', 'purchase_cost');
        // Sort by highest acquisition cost when 'view=purchase_cost' is explicitly passed; otherwise sort alphabetically by name.
        if ($view === 'purchase_cost' && $request->has('view')) {
            $query->orderByDesc('acquisition_cost');
        } else {
            $query->orderBy('name');
        }

        // Paginate 15 depreciation records per page while preserving active query string filters.
        $assets = $query->paginate(15)->withQueryString();

        // Calculate aggregate statistics for all depreciable assets across the entire capitalized PPE portfolio.
        $allEligible = Asset::whereNotNull('acquisition_cost')
            ->where('acquisition_cost', '>=', $threshold)
            ->get();

        // Sum total historical acquisition cost across all capitalized assets.
        $totalAcquisitionCost = $allEligible->sum(fn ($a) => (float) $a->acquisition_cost);
        // Sum accumulated depreciation to date via Asset::getAccumulatedDepreciationAttribute().
        $totalAccumulatedDepreciation = $allEligible->sum(fn ($a) => $a->accumulated_depreciation);
        // Sum current net book value via Asset::getCurrentBookValueAttribute().
        $totalCurrentBookValue = $allEligible->sum(fn ($a) => $a->current_book_value);
        // Sum annual depreciation expense via Asset::getAnnualDepreciationAttribute().
        $totalAnnualDepreciation = $allEligible->sum(fn ($a) => $a->annual_depreciation);

        // Fetch all asset categories ordered alphabetically for filter controls.
        $categories = AssetCategory::orderBy('name')->get();

        // Render resources/views/asset-financials/depreciation.blade.php with paginated assets and KPI totals.
        return view('asset-financials.depreciation', compact(
            'assets',
            'categories',
            'totalAcquisitionCost',
            'totalAccumulatedDepreciation',
            'totalCurrentBookValue',
            'totalAnnualDepreciation'
        ));
    }

    /**
     * Update depreciation parameters for a specific asset.
     * Invoked by POST /financials/depreciation/{asset} (`financials.depreciation.update` in routes/web.php).
     */
    public function update(Request $request, Asset $asset)
    {
        // Enforce capitalization threshold: Items below threshold cannot have depreciation or salvage value
        if (!$asset->is_capitalized_ppe) {
            $thresholdFormatted = number_format(\App\Services\PhilippineAccountingStandardService::CAPITALIZATION_THRESHOLD, 2);
            return redirect()->back()->with('error', "Items with acquisition cost below â‚±{$thresholdFormatted} are classified as Semi-Expendable Property and cannot have a depreciation schedule or salvage value.");
        }

        // Strip currency symbols, commas, and spaces from formatted salvage_value input before numeric validation.
        if ($request->has('salvage_value') && is_string($request->salvage_value)) {
            $clean = trim(str_replace([',', 'â‚±', '$', 'PHP', ' '], '', $request->salvage_value));
            $request->merge(['salvage_value' => $clean === '' ? null : $clean]);
        }

        // Validate useful lifespan (1-50 years) and ensure optional salvage value does not exceed acquisition cost.
        $validated = $request->validate([
            'useful_life_years' => 'required|integer|min:1|max:50',
            'salvage_value'     => 'nullable|numeric|min:0|lte:' . ($asset->acquisition_cost ?? 999999999),
        ], [
            'salvage_value.lte' => 'The salvage value cannot exceed the original acquisition cost.',
        ]);

        // Persist the updated depreciation parameters on the Asset model.
        $asset->update($validated);

        // Return to the previous page with a confirmation flash message.
        return redirect()->back()->with('success', "Depreciation parameters for '{$asset->name}' successfully updated.");
    }

    /**
     * Export the depreciation schedule to CSV.
     * Invoked by GET /financials/depreciation/export (`financials.depreciation.export` in routes/web.php).
     */
    public function export(Request $request): StreamedResponse
    {
        // Load all assets with positive acquisition cost, ordered alphabetically by name, for full financial reporting.
        $assets = Asset::with(['category', 'location'])
            ->whereNotNull('acquisition_cost')
            ->where('acquisition_cost', '>', 0)
            ->orderBy('name')
            ->get();

        // Prepare CSV download response headers with a timestamped filename.
        $headers = [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="bdes_depreciation_schedule_' . date('Ymd_His') . '.csv"',
        ];

        // Stream CSV rows directly to PHP output buffer.
        return response()->stream(function () use ($assets) {
            // Open PHP output stream as a writable file handle.
            $handle = fopen('php://output', 'w');
            // Write CSV header row defining all COA and depreciation schedule columns.
            fputcsv($handle, [
                'Asset Code',
                'Asset Name',
                'Category',
                'COA Classification',
                'Purchase Date',
                'Acquisition Cost (PHP)',
                'Useful Life (Years)',
                'Age (Years)',
                'Depreciation Residual Value 20% (PHP)',
                'Calculated Salvage Value (PHP)',
                'Depreciable Amount (PHP)',
                'Annual Depreciation (PHP)',
                'Monthly Depreciation (PHP)',
                'Accumulated Depreciation (PHP)',
                'Current Book Value (PHP)',
                'Depreciation %',
                'Status',
            ]);

            // Iterate through each asset and format its computed financial accessors into CSV columns.
            foreach ($assets as $asset) {
                fputcsv($handle, [
                    $asset->code,
                    $asset->name,
                    $asset->category?->name ?? 'Uncategorized',
                    $asset->coa_classification,
                    $asset->purchase_date?->format('Y-m-d') ?? 'N/A',
                    number_format($asset->acquisition_cost, 2, '.', ''),
                    $asset->effective_useful_life,
                    $asset->age_in_years,
                    number_format($asset->depreciation_residual_value, 2, '.', ''),
                    number_format($asset->calculated_salvage_value, 2, '.', ''),
                    number_format($asset->depreciable_amount, 2, '.', ''),
                    number_format($asset->annual_depreciation, 2, '.', ''),
                    number_format($asset->monthly_depreciation, 2, '.', ''),
                    number_format($asset->accumulated_depreciation, 2, '.', ''),
                    number_format($asset->current_book_value, 2, '.', ''),
                    $asset->depreciation_percentage . '%',
                    ucfirst(str_replace('_', ' ', $asset->status)),
                ]);
            }

            // Close the output stream handle after writing all rows.
            fclose($handle);
        }, 200, $headers);
    }
}

