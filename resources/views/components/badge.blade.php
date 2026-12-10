{{-- Status/Label Badge Component (`<x-badge>`): renders a pill-shaped inline badge with semantic color variants and size presets. --}}
{{-- Connected files: used across 12+ Blade views (e.g., `administration/roles/index.blade.php`, `administration/users/index.blade.php`, `asset-management/assets/index.blade.php`, `asset-operations/deployment/index.blade.php`, `asset-operations/reported-assets/*`) and driven by variant mappings in services such as `app/Services/ReportedAssetService.php`. --}}
{{-- Props: `variant` selects the color scheme (`primary`, `secondary`, `success`, `danger`, `warning`, `info`), `size` controls padding/font scale (`sm`, `md`, `lg`), and `class` appends extra utility classes. --}}
@props([
    'variant' => 'primary',
    'size' => 'md',
    'class' => ''
])

@php
// Shared structural pill classes applied to every badge regardless of variant or size.
$baseClass = 'inline-flex items-center font-semibold rounded-full';

// Map semantic `$variant` prop values to Tailwind background, text, and optional border classes.
$variantClass = match($variant) {
    // Primary blue badge for standard active/default labels.
    'primary' => 'bg-blue-100 text-[#2563EB]',
    // Neutral gray badge for inactive, archived, or secondary metadata.
    'secondary' => 'bg-gray-100 text-[#6B7280]',
    // Green badge for positive states (e.g., Available, Operational, Resolved).
    'success' => 'bg-green-100 text-[#2E7D32]',
    // Red badge for critical or destructive states (e.g., Damaged, Condemned, Overdue).
    'danger' => 'bg-red-100 text-[#DC2626]',
    // Amber badge for caution or pending states (e.g., Under Maintenance, Pending Review).
    'warning' => 'bg-amber-100 text-[#B45309]',
    // Soft blue outlined badge for informational highlights and read-only indicators.
    'info' => 'bg-blue-50 text-[#2563EB] border border-[#60A5FA]/40',
    // Fallback to the primary blue style if an unrecognized variant is passed.
    default => 'bg-blue-100 text-[#2563EB]'
};

// Map `$size` prop values to horizontal/vertical padding and text size utilities.
$sizeClass = match($size) {
    // Compact badge used inside dense data tables and role cards.
    'sm' => 'px-2.5 py-0.5 text-xs',
    // Default medium badge for general status indicators.
    'md' => 'px-3 py-1 text-sm',
    // Larger badge for prominent section or detail summaries.
    'lg' => 'px-4 py-1.5 text-base',
    // Fallback to medium sizing when an unknown size is supplied.
    default => 'px-3 py-1 text-sm'
};
@endphp

{{-- Inline pill container combining base, variant, size, and caller-supplied classes around the slotted badge label/icon. --}}
<span class="{{ $baseClass }} {{ $variantClass }} {{ $sizeClass }} {{ $class }}">
    {{-- Renders whatever text or icon markup the caller places between `<x-badge>` and `</x-badge>`. --}}
    {{ $slot }}
</span>
