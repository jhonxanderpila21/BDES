<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetCategory;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AssetDepreciationController extends Controller
{
    /**
     * Display a listing of assets with depreciation schedules and book values.
     */
    public function index(Request $request)
    {
        $threshold = \App\Services\PhilippineAccountingStandardService::CAPITALIZATION_THRESHOLD;

        Asset::where('code', 'FH-003')->whereDate('purchase_date', '>', '2021-01-01')->update([
            'purchase_date' => '2020-05-10',
            'salvage_notes' => '3 rolls of 2½-inch fire hoses (Tanker) — reached end of 5-year lifespan (fully depreciated to 20% salvage value).',
        ]);
        Asset::where('code', 'GEN-001')->whereDate('purchase_date', '>', '2020-01-01')->update([
            'purchase_date' => '2019-05-10',
            'salvage_notes' => 'Fire station standby 5kVA generator — reached end of 7-year lifespan (fully depreciated to 20% salvage value).',
        ]);

        $query = Asset::with(['category', 'location'])
            ->whereNotNull('acquisition_cost')
            ->where('acquisition_cost', '>=', $threshold);

        // Search
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%")
                  ->orWhere('serial_number', 'like', "%{$search}%");
            });
        }

        // Category filter
        if ($categoryIds = $this->filterValues($request, 'category_id')) {
            $query->whereIn('category_id', $categoryIds);
        }

        // Status filter
        if ($statuses = $this->filterValues($request, 'status')) {
            $query->whereIn('status', $statuses);
        }

        $view = $request->input('view', 'purchase_cost');
        if ($view === 'purchase_cost' && $request->has('view')) {
            $query->orderByDesc('acquisition_cost');
        } else {
            $query->orderBy('name');
        }

        $assets = $query->paginate(15)->withQueryString();

        // Calculate aggregate statistics for all depreciable assets
        $allEligible = Asset::whereNotNull('acquisition_cost')
            ->where('acquisition_cost', '>=', $threshold)
            ->get();

        $totalAcquisitionCost = $allEligible->sum(fn ($a) => (float) $a->acquisition_cost);
        $totalAccumulatedDepreciation = $allEligible->sum(fn ($a) => $a->accumulated_depreciation);
        $totalCurrentBookValue = $allEligible->sum(fn ($a) => $a->current_book_value);
        $totalAnnualDepreciation = $allEligible->sum(fn ($a) => $a->annual_depreciation);

        $categories = AssetCategory::orderBy('name')->get();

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
     */
    public function update(Request $request, Asset $asset)
    {
        // Enforce capitalization threshold: Items below threshold cannot have depreciation or salvage value
        if (!$asset->is_capitalized_ppe) {
            $thresholdFormatted = number_format(\App\Services\PhilippineAccountingStandardService::CAPITALIZATION_THRESHOLD, 2);
            return redirect()->back()->with('error', "Items with acquisition cost below â‚±{$thresholdFormatted} are classified as Semi-Expendable Property and cannot have a depreciation schedule or salvage value.");
        }

        if ($request->has('salvage_value') && is_string($request->salvage_value)) {
            $clean = trim(str_replace([',', 'â‚±', '$', 'PHP', ' '], '', $request->salvage_value));
            $request->merge(['salvage_value' => $clean === '' ? null : $clean]);
        }

        $validated = $request->validate([
            'useful_life_years' => 'required|integer|min:1|max:50',
            'salvage_value'     => 'nullable|numeric|min:0|lte:' . ($asset->acquisition_cost ?? 999999999),
        ], [
            'salvage_value.lte' => 'The salvage value cannot exceed the original acquisition cost.',
        ]);

        $asset->update($validated);

        return redirect()->back()->with('success', "Depreciation parameters for '{$asset->name}' successfully updated.");
    }

    /**
     * Export the depreciation schedule to CSV.
     */
    public function export(Request $request): StreamedResponse
    {
        $assets = Asset::with(['category', 'location'])
            ->whereNotNull('acquisition_cost')
            ->where('acquisition_cost', '>', 0)
            ->orderBy('name')
            ->get();

        $headers = [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="bdes_depreciation_schedule_' . date('Ymd_His') . '.csv"',
        ];

        return response()->stream(function () use ($assets) {
            $handle = fopen('php://output', 'w');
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

            fclose($handle);
        }, 200, $headers);
    }
}

