<?php

// Declare the service namespace for dashboard analytics chart aggregation.
namespace App\Services;

// Import AssetCategory and Deployment models queried to build dashboard chart series.
use App\Models\AssetCategory;
use App\Models\Deployment;
// Import CarbonImmutable so month arithmetic never mutates the base start-of-month instance.
use Carbon\CarbonImmutable;

/**
 * Aggregates dashboard chart data.
 *
 * Each method returns a plain array shaped as { labels: string[], data: int[] }
 * so the view layer stays free of query logic and the frontend stays free of
 * charting configuration built in PHP.
 *
 * Injected into DashboardController::__construct() and consumed by DashboardController::index().
 */
class DashboardChartService
{
    /**
     * Maximum number of slices the categorical palette supports. Categories
     * beyond this are folded into a single "Other" bucket rather than cycling
     * colors, which would make two different categories share a hue.
     */
    private const MAX_CATEGORY_SLICES = 8;

    /**
     * Asset counts per active category, largest first.
     *
     * All active categories (including those with 0 assets) are displayed,
     * and anything past the palette limit is summed into "Other".
     *
     * @return array{labels: list<string>, data: list<int>}
     */
    public function assetsByCategory(): array
    {
        // Query active categories that have at least one asset, ordered from highest to lowest count.
        $categories = AssetCategory::query()
            ->withCount('assets')
            ->where('status', 'active')
            ->orderByDesc('assets_count')
            ->orderBy('name')
            ->get(['id', 'name']);

        // Return empty label/data arrays when no active categories hold assets.
        if ($categories->isEmpty()) {
            return ['labels' => [], 'data' => []];
        }

        // If total categories fit within the 8-slice color palette, return every category directly.
        if ($categories->count() <= self::MAX_CATEGORY_SLICES) {
            return [
                'labels' => $categories->pluck('name')->all(),
                'data' => $categories->pluck('assets_count')->map(fn ($count) => (int) $count)->all(),
            ];
        }

        // Keep the top (MAX_CATEGORY_SLICES - 1) categories and fold the rest into an "Other" bucket.
        $visible = $categories->take(self::MAX_CATEGORY_SLICES - 1);
        $otherTotal = (int) $categories->slice(self::MAX_CATEGORY_SLICES - 1)->sum('assets_count');

        // Return top categories followed by the aggregated "Other" slice for the chart dataset.
        return [
            'labels' => [...$visible->pluck('name')->all(), 'Other'],
            'data' => [
                ...$visible->pluck('assets_count')->map(fn ($count) => (int) $count)->all(),
                $otherTotal,
            ],
        ];
    }

    /**
     * Deployment counts per month over the trailing window, zero-filled so
     * months without deployments render as 0 instead of collapsing the axis.
     *
     * @return array{labels: list<string>, data: list<int>}
     */
    public function monthlyDeploymentTrend(int $months = 12): array
    {
        // Compute the first day of the oldest month in the trailing N-month window.
        $start = CarbonImmutable::now()->startOfMonth()->subMonths($months - 1);

        // Only the date column is loaded, then bucketed in PHP — this keeps the
        // query driver-agnostic (no DATE_FORMAT/strftime branch) at the cost of
        // one narrow column over a bounded, indexed window.
        $counts = Deployment::query()
            ->where('deployment_date', '>=', $start->toDateString())
            ->pluck('deployment_date')
            ->countBy(fn ($date) => $date->format('Y-m'));

        // Initialize parallel axis label and numeric count arrays for the chart.
        $labels = [];
        $data = [];

        // Walk sequentially across each month in the window, zero-filling months with no deployments.
        for ($offset = 0; $offset < $months; $offset++) {
            // Advance immutably by $offset months from the window start.
            $month = $start->addMonths($offset);

            // Format label for display (e.g. "Jan 2026") and look up count by "Y-m" key.
            $labels[] = $month->format('M Y');
            $data[] = (int) ($counts[$month->format('Y-m')] ?? 0);
        }

        // Return parallel chart arrays consumed by the dashboard trend chart script.
        return ['labels' => $labels, 'data' => $data];
    }
}