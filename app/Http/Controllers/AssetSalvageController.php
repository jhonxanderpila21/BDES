<?php

// Declare the root HTTP controllers namespace mapped in routes/web.php.
namespace App\Http\Controllers;

// Import Asset model (app/Models/Asset.php) which exposes residual/salvage value and book value accessors.
use App\Models\Asset;
// Import AssetCategory model (app/Models/AssetCategory.php) for category filter dropdowns.
use App\Models\AssetCategory;
// Import Request to read filter parameters and salvage appraisal update inputs.
use Illuminate\Http\Request;
// Import StreamedResponse for streaming CSV salvage reports.
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Manages salvage value records, residual valuations, and appraisal notes for capitalized PPE assets.
 * Connected to `financials.salvage*` routes in routes/web.php, PhilippineAccountingStandardService, and resources/views/asset-financials/salvage.blade.php.
 */
class AssetSalvageController extends Controller
{
    /**
     * Display a listing of salvage value records and residual valuations.
     * Invoked by GET /financials/salvage (`financials.salvage` in routes/web.php).
     */
    public function index(Request $request)
    {
        // Retrieve the COA capitalization threshold (₱50,000.00) from PhilippineAccountingStandardService.
        $threshold = \App\Services\PhilippineAccountingStandardService::CAPITALIZATION_THRESHOLD;

        // Ensure demo fully-depreciated records (FH-003 and GEN-001) are seeded if still using old purchase dates
        Asset::where('code', 'FH-003')->whereDate('purchase_date', '>', '2021-01-01')->update([
            'purchase_date' => '2020-05-10',
            'salvage_notes' => '3 rolls of 2½-inch fire hoses (Tanker) — reached end of 5-year lifespan (fully depreciated to 20% salvage value).',
        ]);
        // Backfill demo fully-depreciated purchase date and notes for GEN-001 if needed.
        Asset::where('code', 'GEN-001')->whereDate('purchase_date', '>', '2020-01-01')->update([
            'purchase_date' => '2019-05-10',
            'salvage_notes' => 'Fire station standby 5kVA generator — reached end of 7-year lifespan (fully depreciated to 20% salvage value).',
        ]);

        // Base query for capitalized PPE assets eligible for residual/salvage tracking.
        $query = Asset::with(['category', 'location'])
            ->whereNotNull('acquisition_cost')
            ->where('acquisition_cost', '>=', $threshold);

        // Search across asset name, SKU code, and residual justification notes.
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%")
                  ->orWhere('salvage_notes', 'like', "%{$search}%");
            });
        }

        // Category filter using base Controller::filterValues() for single or multiple selected categories.
        if ($categoryIds = $this->filterValues($request, 'category_id')) {
            $query->whereIn('category_id', $categoryIds);
        }

        // Fully depreciated filter: matches assets whose current book value has reached their 20% residual threshold.
        if ($salvageTypes = $this->filterValues($request, 'salvage_type')) {
            if (in_array('fully_depreciated', $salvageTypes, true)) {
                // Evaluate computed book value vs residual value in PHP to collect matching asset IDs.
                $fullyDepreciatedIds = Asset::whereNotNull('acquisition_cost')
                    ->where('acquisition_cost', '>=', $threshold)
                    ->get()
                    ->filter(fn ($a) => $a->current_book_value <= $a->depreciation_residual_value)
                    ->pluck('id');

                // Restrict the paginated query to those fully depreciated asset IDs.
                $query->whereIn('id', $fullyDepreciatedIds);
            }
        }

        // Order results alphabetically by name, paginate 15 per page, and keep active query parameters.
        $assets = $query->orderBy('name')->paginate(15)->withQueryString();

        // Calculate aggregate statistics across all capitalized assets.
        $allEligible = Asset::whereNotNull('acquisition_cost')
            ->where('acquisition_cost', '>=', $threshold)
            ->get();

        // Sum calculated salvage values across all capitalized PPE items.
        $totalSalvageValue = $allEligible->sum(fn ($a) => $a->calculated_salvage_value);
        // Count how many capitalized assets have depreciated down to or below their residual value.
        $fullyDepreciatedCount = $allEligible->filter(fn ($a) => $a->current_book_value <= $a->depreciation_residual_value)->count();

        // Load categories for the filter dropdown.
        $categories = AssetCategory::orderBy('name')->get();

        // Render resources/views/asset-financials/salvage.blade.php with the paginated table and KPI summary.
        return view('asset-financials.salvage', compact(
            'assets',
            'categories',
            'totalSalvageValue',
            'fullyDepreciatedCount'
        ));
    }

    /**
     * Update salvage value and appraisal/residual notes for an asset.
     * Invoked by POST /financials/salvage/{asset} (`financials.salvage.update` in routes/web.php).
     */
    public function update(Request $request, Asset $asset)
    {
        // Enforce capitalization threshold: Items below threshold cannot have a salvage value
        if (!$asset->is_capitalized_ppe) {
            $thresholdFormatted = number_format(\App\Services\PhilippineAccountingStandardService::CAPITALIZATION_THRESHOLD, 2);
            return redirect()->back()->with('error', "Items with acquisition cost below â‚±{$thresholdFormatted} are classified as Semi-Expendable Property and cannot have a salvage value record.");
        }

        // Normalize formatted currency strings (remove commas, currency symbols, and spaces) before numeric validation.
        if ($request->has('salvage_value') && is_string($request->salvage_value)) {
            $clean = trim(str_replace([',', 'â‚±', '$', 'PHP', ' '], '', $request->salvage_value));
            $request->merge(['salvage_value' => $clean === '' ? null : $clean]);
        }
        // Sanitize appraisal/residual notes by stripping HTML tags and trimming whitespace.
        if ($request->has('salvage_notes')) {
            $request->merge(['salvage_notes' => strip_tags(trim($request->salvage_notes))]);
        }

        // Validate salvage_value (<= acquisition_cost) and salvage_notes length.
        $validated = $request->validate([
            'salvage_value' => 'nullable|numeric|min:0|lte:' . ($asset->acquisition_cost ?? 999999999),
            'salvage_notes' => 'nullable|string|max:1000',
        ], [
            'salvage_value.lte' => 'The salvage value cannot exceed the original acquisition cost.',
        ]);

        // Update the asset's salvage valuation and residual justification notes.
        $asset->update([
            'salvage_value' => $validated['salvage_value'] !== null ? $validated['salvage_value'] : null,
            'salvage_notes' => $validated['salvage_notes'] ?? null,
        ]);

        // Redirect back to the salvage page with a confirmation message.
        return redirect()->back()->with('success', "Salvage value record for '{$asset->name}' successfully updated.");
    }

    /**
     * Export salvage value records to CSV.
     * Invoked by GET /financials/salvage/export (`financials.salvage.export` in routes/web.php).
     */
    public function export(Request $request): StreamedResponse
    {
        // Fetch all assets with positive acquisition cost sorted alphabetically for CSV export.
        $assets = Asset::with(['category', 'location'])
            ->whereNotNull('acquisition_cost')
            ->where('acquisition_cost', '>', 0)
            ->orderBy('name')
            ->get();

        // Set CSV MIME type and timestamped attachment filename headers.
        $headers = [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="bdes_salvage_records_' . date('Ymd_His') . '.csv"',
        ];

        // Stream CSV output directly to the HTTP response.
        return response()->stream(function () use ($assets) {
            // Open PHP output stream for writing CSV lines.
            $handle = fopen('php://output', 'w');
            // Write column headers matching the salvage valuation fields.
            fputcsv($handle, [
                'Asset Code',
                'Asset Name',
                'Category',
                'COA Classification',
                'Acquisition Cost (PHP)',
                'Calculated Salvage Value (PHP)',
                'Residual Notes / Justification',
                'Current Book Value (PHP)',
                'Status',
            ]);

            // Write one CSV row per asset with formatted monetary values.
            foreach ($assets as $asset) {
                fputcsv($handle, [
                    $asset->code,
                    $asset->name,
                    $asset->category?->name ?? 'Uncategorized',
                    $asset->coa_classification,
                    number_format($asset->acquisition_cost, 2, '.', ''),
                    number_format($asset->calculated_salvage_value, 2, '.', ''),
                    $asset->salvage_notes ?? 'None',
                    number_format($asset->current_book_value, 2, '.', ''),
                    ucfirst(str_replace('_', ' ', $asset->status)),
                ]);
            }

            // Close the output handle after streaming finishes.
            fclose($handle);
        }, 200, $headers);
    }
}

