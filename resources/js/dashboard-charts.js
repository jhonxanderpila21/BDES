// Dashboard Chart.js initializer, loaded on resources/views/dashboard/index.blade.php via @vite('resources/js/dashboard-charts.js').
// Visualizes aggregated metrics provided by App\Services\DashboardChartService via DashboardController::index.

// Tree-shake only the required Chart.js components for doughnut charts to keep bundle size small.
import {
	ArcElement,         // Renders circular arc slices in doughnut/pie charts
	CategoryScale,      // Handles categorical x/label scales
	Chart,              // Core Chart.js constructor and defaults registry
	DoughnutController, // Controller powering type: 'doughnut' charts
	Legend,             // Chart legend plugin (configured hidden in favor of custom HTML breakdown cards)
	Tooltip,            // Interactive hover tooltip plugin
} from 'chart.js';

// Register imported Chart.js controllers, elements, and plugins globally before instantiating charts.
Chart.register(
	ArcElement,
	CategoryScale,
	DoughnutController,
	Legend,
	Tooltip,
);

// Categorical hues, assigned by slot index and never cycled — a 9th series
// would repeat a hue, so the backend (DashboardChartService::MAX_CATEGORY_SLICES) folds anything past slot 8 into "Other".
const SERIES = ['#2a78d6', '#eb6834', '#1baf7a', '#eda100', '#e87ba4', '#008300', '#4a3aa7', '#e34948'];

// White slice border color creating crisp visual separation between doughnut segments.
const SURFACE = '#ffffff';
// Secondary ink color matching the dashboard's muted neutral typography.
const INK_SECONDARY = '#52514e';

// Apply consistent system font stack and secondary text color across all Chart.js instances on this page.
Chart.defaults.font.family = 'system-ui, -apple-system, "Segoe UI", sans-serif';
Chart.defaults.color = INK_SECONDARY;

/**
 * Custom Chart.js plugin to draw total count & descriptor right inside the center cutout circle.
 */
const centerTotalPlugin = {
	// Unique identifier used by Chart.js plugin lifecycle.
	id: 'centerTotal',
	// Hook invoked before chart datasets are drawn onto the 2D canvas.
	beforeDraw(chart) {
		// Extract the 2D canvas rendering context and save transform/style state.
		const { ctx } = chart;
		ctx.save();
		// Sum all category counts from the first dataset to compute total assets displayed.
		const dataset = chart.data.datasets[0];
		const total = dataset?.data?.reduce((sum, value) => sum + value, 0) || 0;

		// Read the rendered geometry of dataset 0 to locate the exact center coordinates of the doughnut ring.
		const meta = chart.getDatasetMeta(0);
		if (!meta || !meta.data || !meta.data[0]) {
			// Restore context and abort early if arc geometry is not yet initialized.
			ctx.restore();
			return;
		}

		// Center X/Y coordinates of the doughnut chart cutout.
		const centerX = meta.data[0].x;
		const centerY = meta.data[0].y;

		// Center-align text both horizontally and vertically around (centerX, centerY).
		ctx.textAlign = 'center';
		ctx.textBaseline = 'middle';

		// Equipment Total (large bold numeric readout above center)
		ctx.font = 'bold 26px system-ui, -apple-system, sans-serif';
		ctx.fillStyle = '#000000';
		ctx.fillText(total.toLocaleString(), centerX, centerY - 10);

		// Units Tagline (uppercase descriptor below the total count)
		ctx.font = '700 10px system-ui, -apple-system, sans-serif';
		ctx.fillStyle = '#000000';
		ctx.fillText('TOTAL ASSETS', centerX, centerY + 14);

		// Restore canvas state so subsequent chart drawing is unaffected.
		ctx.restore();
	},
};

/**
 * Reads the JSON payload rendered alongside a canvas (e.g., <script id="assets-by-category-data"> in dashboard/index.blade.php).
 * Returns null when the block is absent or carries no data points.
 */
function readChartData(name) {
	// Locate the inline JSON script element injected by Blade.
	const holder = document.getElementById(`${name}-data`);
	if (!holder) return null;

	try {
		// Parse the JSON payload shaped as { labels: string[], data: number[] }.
		const payload = JSON.parse(holder.textContent);
		// Ensure non-empty labels exist before rendering a chart.
		return payload?.labels?.length ? payload : null;
	} catch (error) {
		// Log malformed JSON without crashing the rest of the dashboard scripts.
		console.error(`Invalid chart payload for "${name}"`, error);
		return null;
	}
}

/**
 * Mounts the "Assets by Category" doughnut chart on <canvas data-chart="assets-by-category">.
 */
function renderAssetsByCategory() {
	// Locate the target canvas and its matching JSON data script in dashboard/index.blade.php.
	const canvas = document.querySelector('[data-chart="assets-by-category"]');
	const payload = readChartData('assets-by-category');
	if (!canvas || !payload) return;

	// Precompute total asset count for percentage calculations inside tooltip callbacks.
	const total = payload.data.reduce((sum, value) => sum + value, 0);

	// Instantiate the Chart.js doughnut chart on the canvas element.
	new Chart(canvas, {
		type: 'doughnut',
		data: {
			// Category names from AssetCategory::name (or "Other" if > 8 categories).
			labels: payload.labels,
			datasets: [{
				// Asset count per category.
				data: payload.data,
				// Map each slice to its corresponding color in SERIES (matches Blade $palette order).
				backgroundColor: payload.labels.map((_, index) => SERIES[index]),
				// Crisp white divider border between slices.
				borderColor: SURFACE,
				borderWidth: 2,
				// Pop slice outward slightly on hover for visual feedback.
				hoverOffset: 8,
			}],
		},
		// Attach custom centerTotalPlugin to render the aggregate count inside the cutout.
		plugins: [centerTotalPlugin],
		options: {
			responsive: true,
			maintainAspectRatio: false, // Allows parent Tailwind container height (h-64) to size the chart
			cutout: '66%',              // Inner hole diameter ratio leaving space for centerTotalPlugin
			plugins: {
				legend: {
					// Hidden because dashboard/index.blade.php renders a custom scrollable breakdown list beside the chart.
					display: false,
				},
				tooltip: {
					callbacks: {
						// Format hover tooltip as " Category: N units (XX.X%)".
						label: (context) => {
							const value = context.parsed;
							const share = total ? ((value / total) * 100).toFixed(1) : '0.0';
							return ` ${context.label}: ${value} units (${share}%)`;
						},
					},
				},
			},
		},
	});
}

// Initialize all dashboard charts once the HTML document and inline JSON payloads are parsed.
document.addEventListener('DOMContentLoaded', () => {
	renderAssetsByCategory();
});
