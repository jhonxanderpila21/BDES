<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Normalize a filter parameter (string or array) into a non-empty array of string values.
     */
    protected function filterValues(Request $request, string $key): array
    {
        $raw = $request->input($key);
        if (is_array($raw)) {
            return array_values(array_filter(array_map('strval', $raw), fn ($v) => trim($v) !== ''));
        }

        $str = trim((string) $raw);
        return $str !== '' ? [$str] : [];
    }
}
