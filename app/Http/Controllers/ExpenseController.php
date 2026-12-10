<?php

// Declare the controller namespace under App\Http\Controllers
namespace App\Http\Controllers;

// Import ExpenseLedgerService which aggregates financial outlays across assets, maintenance, restocks, etc.
use App\Services\ExpenseLedgerService;
// Import Request to read query parameters for filtering, sorting, and pagination
use Illuminate\Http\Request;
// Import StreamedResponse for streaming large CSV downloads directly to the browser
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Controller for the Admin-only Asset Financials Expenses Ledger (routes/web.php: financials.expenses & financials.expenses.export).
 * Protected by the 'role:administrator,barangay_captain' middleware group in routes/web.php.
 */
class ExpenseController extends Controller
{
    /**
     * Display the consolidated expenses ledger.
     * Handles GET /financials/expenses (route 'financials.expenses') and renders resources/views/asset-financials/expenses.blade.php.
     */
    public function index(Request $request)
    {
        // Collect and normalize filter, search, receipt flag, and sorting parameters from the query string
        $filters = [
            'category'     => $request->get('category', 'all'),
            'search'       => $request->get('search'),
            'date_from'    => $request->get('date_from'),
            'date_to'      => $request->get('date_to'),
            'min_amount'   => $request->get('min_amount'),
            'max_amount'   => $request->get('max_amount'),
            'has_receipts' => $request->boolean('has_receipts'),
            'sort_by'      => $request->get('sort_by', 'date'),
            'sort_dir'     => $request->get('sort_dir', 'asc'),
        ];

        // Retrieve the filtered and sorted ledger collection from ExpenseLedgerService
        $fullLedger = ExpenseLedgerService::getLedger($filters);
        // Compute KPI totals across all categories (preserving other active filters like date/search) so category breakdown cards remain accurate even when filtered to one category
        $kpiLedger = ($filters['category'] ?? 'all') === 'all'
            ? $fullLedger
            : ExpenseLedgerService::getLedger(array_merge($filters, ['category' => 'all']));
        // Summarize total expenditure, counts, and category subtotals via ExpenseLedgerService::getSummaryKpis()
        $kpis = ExpenseLedgerService::getSummaryKpis($kpiLedger);

        // Read the current page number from the query string, defaulting to page 1
        $page = (int) $request->get('page', 1);
        // Wrap the collection in a LengthAwarePaginator with 15 rows per page while preserving active query parameters
        $expenses = ExpenseLedgerService::paginate($fullLedger, 15, $page, [
            'path'  => $request->url(),
            'query' => $request->query(),
        ]);

        // Render the expenses ledger Blade view with paginated rows, summary KPIs, and active filter values
        return view('asset-financials.expenses', compact('expenses', 'kpis', 'filters'));
    }

    /**
     * Export the filtered expenses ledger to CSV.
     * Handles GET /financials/expenses/export (route 'financials.expenses.export', throttled to 60 requests/min).
     */
    public function export(Request $request): StreamedResponse
    {
        // Read the same filter and sort parameters used by index() so the CSV matches the user's current view
        $filters = [
            'category'     => $request->get('category', 'all'),
            'search'       => $request->get('search'),
            'date_from'    => $request->get('date_from'),
            'date_to'      => $request->get('date_to'),
            'min_amount'   => $request->get('min_amount'),
            'max_amount'   => $request->get('max_amount'),
            'has_receipts' => $request->boolean('has_receipts'),
            'sort_by'      => $request->get('sort_by', 'date'),
            'sort_dir'     => $request->get('sort_dir', 'asc'),
        ];

        // Fetch all matching expense entries without pagination
        $ledger = ExpenseLedgerService::getLedger($filters);
        // Build a dated download filename (e.g., bdes-expenses-ledger-2026-12-10.csv)
        $filename = 'bdes-expenses-ledger-' . date('Y-m-d') . '.csv';

        // Stream the CSV output directly to php://output to avoid buffering the entire file in memory
        return response()->streamDownload(function () use ($ledger) {
            // Open PHP's output stream for writing CSV rows
            $handle = fopen('php://output', 'w');

            // UTF-8 BOM for proper Excel rendering of ₱ and special characters
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            // Write the CSV header row defining all exported financial columns
            fputcsv($handle, [
                'Date',
                'Category',
                'Item / Description',
                'Reference / Code',
                'Quantity',
                'Unit Cost (PHP)',
                'Total Cost (PHP)',
                'Recorded By',
                'Receipts Attached',
                'Notes',
            ]);

            // Iterate through each expense entry and write a sanitized, formatted CSV row
            foreach ($ledger as $row) {
                fputcsv($handle, [
                    $row->formatted_date,
                    $row->category_label,
                    self::sanitizeCsvCell($row->item_name),
                    self::sanitizeCsvCell($row->reference),
                    $row->quantity,
                    // Format currency figures to 2 decimal places without thousands separators for spreadsheet compatibility
                    number_format($row->unit_cost, 2, '.', ''),
                    number_format($row->total_cost, 2, '.', ''),
                    self::sanitizeCsvCell($row->recorded_by ?? 'N/A'),
                    $row->receipts_count > 0 ? 'Yes (' . $row->receipts_count . ' file/s)' : 'No',
                    self::sanitizeCsvCell($row->notes ?? ''),
                ]);
            }

            // Close the output stream handle once all rows have been written
            fclose($handle);
        }, $filename, [
            // Set CSV MIME type with UTF-8 charset and force file download via Content-Disposition
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * Sanitize cell against CSV injection (=, +, -, @).
     * Prevents spreadsheet applications from interpreting user-supplied text as executable formulas.
     */
    protected static function sanitizeCsvCell(?string $value): string
    {
        // Return empty string immediately when the field is null
        if ($value === null) {
            return '';
        }

        // Remove surrounding whitespace before checking leading characters
        $trimmed = trim($value);
        // Prefix formula-triggering leading characters (=, +, -, @, tab, carriage return) with a single quote
        if (preg_match('/^[\=\+\-\@\t\r]/', $trimmed)) {
            return "'" . $trimmed;
        }

        // Return the safe trimmed string
        return $trimmed;
    }
}

