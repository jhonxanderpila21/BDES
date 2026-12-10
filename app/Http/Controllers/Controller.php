<?php

// Declare the root HTTP Controllers namespace shared by all web and Auth controllers.
namespace App\Http\Controllers;

// Import Request to extract query/body filter inputs in child controllers.
use Illuminate\Http\Request;

/**
 * Abstract base controller extended by all application and Auth controllers in `app/Http/Controllers`.
 * Provides shared helper utilities such as `filterValues()` used by listing/report controllers
 * (e.g., `AssetController`, `MaintenanceController`, `ReportController`, `UserController`).
 */
abstract class Controller
{
    /**
     * Normalize a filter parameter (string or array) into a non-empty array of string values.
     *
     * Supports both single-select inputs (`?status=active`) and multi-select filter inputs (`?status[]=active&status[]=inactive`).
     */
    protected function filterValues(Request $request, string $key): array
    {
        // Retrieve the raw query or body input value for the given filter key.
        $raw = $request->input($key);
        // Handle multi-value array parameters (e.g., checkbox groups or multi-select dropdowns).
        if (is_array($raw)) {
            // Convert each element to string, drop empty/whitespace-only entries, and re-index keys sequentially.
            return array_values(array_filter(array_map('strval', $raw), fn ($v) => trim($v) !== ''));
        }

        // For scalar inputs, cast to string and trim surrounding whitespace.
        $str = trim((string) $raw);
        // Return a single-element array if non-empty, or an empty array so callers can check truthiness directly.
        return $str !== '' ? [$str] : [];
    }
}
