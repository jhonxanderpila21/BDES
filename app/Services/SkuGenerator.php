<?php

// Declare the service namespace for unique asset SKU and component code generation.
namespace App\Services;

// Import Asset model to query existing `assets.code` values and avoid collisions.
use App\Models\Asset;
// Import AssetCategory model to resolve category names into SKU prefixes.
use App\Models\AssetCategory;
// Import AssetType model to resolve asset type names into SKU prefixes.
use App\Models\AssetType;
// Import Attachment model to query existing component (`attachments.code`) values including soft-deleted rows.
use App\Models\Attachment;
// Import Str helper for random fallback codes when batch generation yields nothing.
use Illuminate\Support\Str;

/**
 * Generates sequential, human-readable SKU codes (`PREFIX-001`) for Assets and Attachments/Components (`CMP-001`).
 *
 * Connected to `AssetController::store()` (`generateBatch()`) and `AttachmentController::index()` / `store()`
 * (`nextComponentNumber()`, `generateComponentBatch()`).
 */
class SkuGenerator
{
    /**
     * Generate an appropriate prefix based on type, category, or asset name.
     */
    public static function derivePrefix(?string $typeName = null, ?string $categoryName = null, ?string $assetName = null): string
    {
        // 1. Try Asset Type Name
        if (!empty($typeName)) {
            // Attempt to extract a standard or acronym prefix from the AssetType name first.
            $prefix = self::cleanPrefixCandidate($typeName);
            if (!empty($prefix)) {
                return $prefix;
            }
        }

        // 2. Try Category Name
        if (!empty($categoryName)) {
            // Fall back to the AssetCategory name if no type prefix was resolved.
            $prefix = self::cleanPrefixCandidate($categoryName);
            if (!empty($prefix)) {
                return $prefix;
            }
        }

        // 3. Try Asset Name
        if (!empty($assetName)) {
            // Fall back to the Asset name itself when both type and category are absent/unusable.
            $prefix = self::cleanPrefixCandidate($assetName);
            if (!empty($prefix)) {
                return $prefix;
            }
        }

        // Default generic asset prefix when no descriptive input yields characters.
        return 'AST';
    }

    /**
     * Helper to derive a 2-4 letter uppercase prefix from a name string.
     */
    private static function cleanPrefixCandidate(string $text): string
    {
        // Strip punctuation and non-alphanumeric characters, keeping spaces for word splitting.
        $text = trim(preg_replace('/[^a-zA-Z0-9\s]/', '', $text));
        if (empty($text)) {
            return '';
        }

        // Common known mappings for disaster management equipment
        // Lowercase once for deterministic keyword matching against BDRRMC equipment categories.
        $lower = strtolower($text);
        if (str_contains($lower, 'extinguisher')) return 'FE';
        if (str_contains($lower, 'generator')) return 'GEN';
        if (str_contains($lower, 'first aid') || str_contains($lower, 'trauma')) return 'FAK';
        if (str_contains($lower, 'defibrillator') || str_contains($lower, 'aed')) return 'AED';
        if (str_contains($lower, 'stretcher')) return 'STR';
        if (str_contains($lower, 'radio') || str_contains($lower, 'transceiver')) return 'RAD';
        if (str_contains($lower, 'vehicle') || str_contains($lower, 'patrol') || str_contains($lower, 'multicab')) return 'VEH';
        if (str_contains($lower, 'boat') || str_contains($lower, 'watercraft')) return 'BOT';
        if (str_contains($lower, 'megaphone') || str_contains($lower, 'siren')) return 'MEG';
        if (str_contains($lower, 'rope') || str_contains($lower, 'harness')) return 'ROP';

        // Split multi-word names into non-empty tokens to build an acronym.
        $words = array_values(array_filter(explode(' ', $text)));
        if (count($words) >= 2) {
            $initials = '';
            foreach ($words as $w) {
                // Skip common English stop-words/conjunctions so acronyms stay meaningful.
                if (in_array(strtolower($w), ['and', '&', 'of', 'for', 'the', 'in', 'on', 'at', 'to', 'a', 'an'])) {
                    continue;
                }
                // Append the uppercase first character of each significant word up to 4 letters.
                $initials .= strtoupper($w[0]);
                if (strlen($initials) >= 4) {
                    break;
                }
            }
            // Return acronym when at least 2 letters were collected.
            if (strlen($initials) >= 2) {
                return $initials;
            }
        }

        // Single word: take first 3 alphanumeric characters
        return strtoupper(substr($words[0] ?? 'AST', 0, 3));
    }

    /**
     * Generate N unique sequential SKUs/Codes.
     *
     * Called by `AssetController::store()` when creating single or bulk quantity asset records.
     *
     * @param int $quantity
     * @param int|null $categoryId
     * @param int|null $typeId
     * @param string|null $assetName
     * @return array<string>
     */
    public static function generateBatch(int $quantity = 1, ?int $categoryId = null, ?int $typeId = null, ?string $assetName = null): array
    {
        // Clamp batch size between 1 and 100 units per submission.
        $quantity = max(1, min($quantity, 100));

        // Load optional AssetCategory and AssetType records for prefix derivation.
        $category = $categoryId ? AssetCategory::find($categoryId) : null;
        $type = $typeId ? AssetType::find($typeId) : null;

        // Derive the uppercase prefix (e.g. `GEN`, `RAD`, `AST`).
        $prefix = self::derivePrefix($type?->name, $category?->name, $assetName);

        // Find existing codes matching {PREFIX}-###
        $existingCodes = Asset::where('code', 'LIKE', "{$prefix}-%")
            ->pluck('code')
            ->toArray();

        // Scan existing codes to find the highest integer suffix already assigned for this prefix.
        $highest = 0;
        foreach ($existingCodes as $c) {
            if (preg_match('/^' . preg_quote($prefix, '/') . '-(\d+)$/', $c, $matches)) {
                $num = (int)$matches[1];
                if ($num > $highest) {
                    $highest = $num;
                }
            }
        }

        // Start generating candidate codes from `$highest + 1` until `$quantity` unique codes are collected.
        $generated = [];
        $candidateNum = $highest + 1;

        while (count($generated) < $quantity) {
            // Format code with at least 3 zero-padded digits (e.g. `GEN-001`).
            $code = sprintf('%s-%03d', $prefix, $candidateNum);

            // Double check uniqueness in DB and in current batch
            if (!in_array($code, $generated, true) && !Asset::where('code', $code)->exists()) {
                $generated[] = $code;
            }
            // Increment sequence number for the next unit or collision retry.
            $candidateNum++;
        }

        // Return ordered list of unique SKU strings.
        return $generated;
    }

    /**
     * Generate a single unique SKU/Code.
     */
    public static function generate(?int $categoryId = null, ?int $typeId = null, ?string $assetName = null): string
    {
        // Delegate to `generateBatch(1, ...)` and fall back to a random 6-char `AST-` code if empty.
        $batch = self::generateBatch(1, $categoryId, $typeId, $assetName);
        return $batch[0] ?? ('AST-' . strtoupper(Str::random(6)));
    }

    /**
     * Get the next sequential component number for a given prefix (e.g., 3 for CMP-003).
     *
     * Used by `AttachmentController::index()` to preview the next component code in the UI.
     */
    public static function nextComponentNumber(string $prefix = 'CMP'): int
    {
        // Normalize prefix to uppercase, defaulting to `'CMP'`.
        $prefix = strtoupper(trim($prefix)) ?: 'CMP';

        // Include soft-deleted (`withTrashed()`) Attachment rows so archived component codes are never reused.
        $existingCodes = Attachment::withTrashed()
            ->where('code', 'LIKE', "{$prefix}-%")
            ->pluck('code')
            ->toArray();

        // Determine the highest numeric suffix across all active and archived component codes.
        $highest = 0;
        foreach ($existingCodes as $c) {
            if (preg_match('/^' . preg_quote($prefix, '/') . '-(\d+)$/', $c, $matches)) {
                $num = (int) $matches[1];
                if ($num > $highest) {
                    $highest = $num;
                }
            }
        }

        // Return next available integer sequence number.
        return $highest + 1;
    }

    /**
     * Generate N unique sequential component codes (e.g., CMP-001, CMP-002).
     *
     * Called by `AttachmentController::store()` when creating component/attachment records.
     *
     * @param int $quantity
     * @param string $prefix
     * @return array<string>
     */
    public static function generateComponentBatch(int $quantity = 1, string $prefix = 'CMP'): array
    {
        // Clamp quantity between 1 and 100 and normalize prefix.
        $quantity = max(1, min($quantity, 100));
        $prefix = strtoupper(trim($prefix)) ?: 'CMP';

        // Initialize output array starting from `nextComponentNumber($prefix)`.
        $generated = [];
        $candidateNum = self::nextComponentNumber($prefix);

        while (count($generated) < $quantity) {
            // Format component code as `{PREFIX}-###` (e.g. `CMP-001`).
            $code = sprintf('%s-%03d', $prefix, $candidateNum);

            // Verify uniqueness against both the current batch and all Attachment rows (including trashed).
            if (!in_array($code, $generated, true) && !Attachment::withTrashed()->where('code', $code)->exists()) {
                $generated[] = $code;
            }
            // Advance candidate sequence counter.
            $candidateNum++;
        }

        // Return list of unique sequential component codes.
        return $generated;
    }
}

