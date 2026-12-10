<?php

// Declare the service namespace for Philippine government asset accounting rules.
namespace App\Services;

// Import the Asset Eloquent model referenced for COA valuation & depreciation accessors.
use App\Models\Asset;
// Import Carbon for date handling if lifecycle/depreciation calculations are extended.
use Carbon\Carbon;

/**
 * Encapsulates Philippine Commission on Audit (COA) Circular No. 2022-004 and GAM for LGUs
 * capitalization thresholds, useful life schedules, residual rates, and depreciation helpers.
 *
 * Used by `App\Models\Asset` accessors (`is_capitalized_ppe`, `is_semi_expendable`, `classification`,
 * residual/depreciation calculations), `AssetController` (`store`, `update`),
 * `AssetDepreciationController`, and `AssetSalvageController`.
 */
class PhilippineAccountingStandardService
{
    /**
     * Statutory capitalization threshold for tangible items.
     * Set to ₱50,000.00 per COA Circular No. 2022-004 for Property, Plant, and Equipment (PPE).
     * Items below this threshold are classified as Semi-Expendable Property and are non-depreciable.
     */
    // Constant referenced by `AssetController`, `AssetDepreciationController`, and `AssetSalvageController`.
    public const CAPITALIZATION_THRESHOLD = 50000.00;

    /**
     * Standard salvage / residual limit rate (20%)
     */
    // Default 20% salvage rate applied in `Asset` residual accessors and `AssetController::update()`.
    public const DEFAULT_RESIDUAL_RATE = 0.20;

    /**
     * Standard residual rate (20%) used in straight-line depreciation value computations.
     */
    // Default 20% residual rate applied in `Asset` depreciation residual accessors.
    public const DEPRECIATION_RESIDUAL_RATE = 0.20;

    /**
     * Default useful life (in years) by asset category / type under COA GAM for LGUs.
     */
    // Maps disaster-management equipment categories to standard COA estimated useful lives.
    public const USEFUL_LIFE_SCHEDULE = [
        'Transportation'         => 7, // Emergency Ambulances, Rescue Patrol Vehicles, Disaster Response Pickups
        'Emergency Equipment'    => 7, // Heavy Generator Sets, Flood Pumping Systems, Water Filtration Units
        'Rescue Equipment'       => 5, // Rescue Boats, Chainsaws, Hydraulic Cutters, Extrication Tools
        'Communication Devices'  => 5, // VHF/UHF Two-Way Radios, Repeaters, Satellite Base Stations
        'Medical Supplies'       => 5, // Automated External Defibrillators (AED), Emergency Monitors
        'Information Technology' => 5, // Disaster Ops Monitoring Laptops, Server Units, CCTV Hubs
        'Default PPE'            => 5, // Standard Tangible Plant, Property, and Equipment
    ];

    /**
     * Check if the asset's acquisition cost qualifies as Capitalized Property, Plant, and Equipment (PPE).
     */
    public static function isCapitalizedPpe(?float $acquisitionCost): bool
    {
        // Require a non-null cost at or above the ₱50,000.00 COA PPE capitalization threshold.
        return $acquisitionCost !== null && $acquisitionCost >= self::CAPITALIZATION_THRESHOLD;
    }

    /**
     * Check if the asset's acquisition cost qualifies as Semi-Expendable Property (< ₱50,000.00).
     */
    public static function isSemiExpendable(?float $acquisitionCost): bool
    {
        // Items costing strictly more than ₱0.00 and below ₱50,000.00 fall under Semi-Expendable Property.
        return $acquisitionCost !== null && $acquisitionCost > 0 && $acquisitionCost < self::CAPITALIZATION_THRESHOLD;
    }

    /**
     * Get the statutory classification label under Philippine COA standards.
     */
    public static function getClassification(?float $acquisitionCost): string
    {
        // Classify costs >= ₱50,000.00 as Capitalized PPE (depreciable).
        if (self::isCapitalizedPpe($acquisitionCost)) {
            return 'Capitalized PPE (₱50,000+)';
        }

        // Classify positive costs < ₱50,000.00 as Semi-Expendable Property (non-depreciable).
        if (self::isSemiExpendable($acquisitionCost)) {
            return 'Semi-Expendable Property (< ₱50,000)';
        }

        // Fall back when acquisition cost is null or 0.
        return 'Unclassified / Zero Cost';
    }

    /**
     * Determine standard useful life in years based on category name or type name.
     */
    public static function getStandardUsefulLife(?string $categoryName = null, ?string $typeName = null): int
    {
        // Concatenate and lowercase category and type names for case-insensitive keyword matching.
        $haystack = strtolower(($categoryName ?? '') . ' ' . ($typeName ?? ''));

        // Match vehicles and response transport units (7-year useful life).
        if (str_contains($haystack, 'transport') || str_contains($haystack, 'vehicle') || str_contains($haystack, 'ambulance') || str_contains($haystack, 'truck')) {
            return self::USEFUL_LIFE_SCHEDULE['Transportation'];
        }

        // Match heavy emergency power/pumping equipment (7-year useful life).
        if (str_contains($haystack, 'generator') || str_contains($haystack, 'power') || str_contains($haystack, 'pump') || str_contains($haystack, 'heavy')) {
            return self::USEFUL_LIFE_SCHEDULE['Emergency Equipment'];
        }

        // Match water/land rescue and extrication gear (5-year useful life).
        if (str_contains($haystack, 'boat') || str_contains($haystack, 'rescue') || str_contains($haystack, 'cutter') || str_contains($haystack, 'saw')) {
            return self::USEFUL_LIFE_SCHEDULE['Rescue Equipment'];
        }

        // Match emergency radio and communications hardware (5-year useful life).
        if (str_contains($haystack, 'radio') || str_contains($haystack, 'communication') || str_contains($haystack, 'base') || str_contains($haystack, 'repeater')) {
            return self::USEFUL_LIFE_SCHEDULE['Communication Devices'];
        }

        // Match medical and life-saving emergency devices (5-year useful life).
        if (str_contains($haystack, 'medical') || str_contains($haystack, 'aed') || str_contains($haystack, 'defibrillator') || str_contains($haystack, 'first aid')) {
            return self::USEFUL_LIFE_SCHEDULE['Medical Supplies'];
        }

        // Match IT, monitoring, and surveillance equipment (5-year useful life).
        if (str_contains($haystack, 'computer') || str_contains($haystack, 'laptop') || str_contains($haystack, 'server') || str_contains($haystack, 'cctv')) {
            return self::USEFUL_LIFE_SCHEDULE['Information Technology'];
        }

        // Default to standard 5-year PPE useful life when no specific category keywords match.
        return self::USEFUL_LIFE_SCHEDULE['Default PPE'];
    }

    /**
     * Compute statutory salvage value.
     * Enforces COA limit: Items < ₱50,000 cannot have a salvage value (returns 0.00).
     */
    public static function calculateSalvageValue(?float $acquisitionCost, ?float $customSalvage = null): float
    {
        // Semi-expendable or zero-cost items cannot carry a salvage value under COA rules.
        if (!self::isCapitalizedPpe($acquisitionCost)) {
            return 0.0;
        }

        // When a positive custom salvage value is supplied, cap it at the acquisition cost and round to 2 decimals.
        if ($customSalvage !== null && $customSalvage > 0) {
            return round(min($customSalvage, $acquisitionCost), 2);
        }

        // Otherwise compute the default 20% residual value rounded to centavos.
        return round($acquisitionCost * self::DEFAULT_RESIDUAL_RATE, 2);
    }

    /**
     * Compute 5% residual value used for depreciation calculations.
     */
    public static function calculateDepreciationResidualValue(?float $acquisitionCost): float
    {
        // Non-capitalized assets have zero depreciation residual value.
        if (!self::isCapitalizedPpe($acquisitionCost)) {
            return 0.0;
        }

        // Multiply acquisition cost by the configured `DEPRECIATION_RESIDUAL_RATE` and round to 2 decimals.
        return round($acquisitionCost * self::DEPRECIATION_RESIDUAL_RATE, 2);
    }

    /**
     * Compute depreciable amount under Philippine COA Straight-Line method (using 5% residual value by default).
     * Enforces limit: Items < ₱50,000 cannot have depreciation (returns 0.00).
     */
    public static function calculateDepreciableAmount(?float $acquisitionCost, ?float $residualValue = null): float
    {
        // Only Capitalized PPE items (>= ₱50,000) are subject to depreciation.
        if (!self::isCapitalizedPpe($acquisitionCost)) {
            return 0.0;
        }

        // Use the provided residual value or fall back to the calculated standard depreciation residual value.
        $residual = $residualValue ?? self::calculateDepreciationResidualValue($acquisitionCost);
        // Depreciable amount equals cost minus residual value, clamped at 0.0 minimum.
        return max(0.0, round($acquisitionCost - $residual, 2));
    }

    /**
     * Automatically populate COA depreciation and salvage parameters for a newly stored asset.
     *
     * Called by `AssetController::store()` before creating `Asset` records.
     */
    public static function applyCoaAccountingParameters(array $attributes, ?string $categoryName = null, ?string $typeName = null): array
    {
        // Extract numeric acquisition cost from validated input attributes (defaulting to 0.0).
        $cost = isset($attributes['acquisition_cost']) ? (float) $attributes['acquisition_cost'] : 0.0;

        if ($cost < self::CAPITALIZATION_THRESHOLD) {
            // Semi-Expendable Property: Non-depreciable, ₱0.00 salvage value
            $attributes['salvage_value'] = 0.00;
            // Preserve custom salvage notes if given, otherwise explain the statutory ₱0.00 residual assignment.
            $attributes['salvage_notes'] = $attributes['salvage_notes']
                ?? 'Semi-Expendable Property (< ₱50,000.00 threshold). Non-depreciable; residual value set to ₱0.00.';

            // Set useful life to standard lifecycle or existing value, but depreciation accessors evaluate to 0
            if (empty($attributes['useful_life_years'])) {
                $attributes['useful_life_years'] = self::getStandardUsefulLife($categoryName, $typeName);
            }
        } else {
            // Capitalized PPE (₱50,000.00+)
            // Auto-populate salvage value and notes only when the form omitted or zeroed out `salvage_value`.
            if (empty($attributes['salvage_value']) || (float) $attributes['salvage_value'] <= 0) {
                $attributes['salvage_value'] = round($cost * self::DEFAULT_RESIDUAL_RATE, 2);
                $attributes['salvage_notes'] = $attributes['salvage_notes']
                    ?? 'Standard 20% residual value applied.';
            }

            // Auto-populate useful life from the COA schedule when not explicitly provided.
            if (empty($attributes['useful_life_years']) || (int) $attributes['useful_life_years'] <= 0) {
                $attributes['useful_life_years'] = self::getStandardUsefulLife($categoryName, $typeName);
            }
        }

        // Return the enriched attribute array for Eloquent persistence.
        return $attributes;
    }
}

