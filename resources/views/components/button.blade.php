{{-- Reusable Action Button Component (`<x-button>`): standardizes button variants, sizes, focus rings, and optional Font Awesome icons across BDES forms and modals. --}}
{{-- Connected views: used across administration, asset management, deployment, maintenance, and location views (e.g., `administration/roles/index.blade.php`, `asset-management/assets/partials/_add_asset_modal.blade.php`, `asset-operations/deployment/index.blade.php`, `tracking-and-reporting/locations/index.blade.php`). --}}
{{-- Props: `type` (`button`/`submit`/`reset`), `variant` (color/border style), `size` (`sm`/`md`/`lg`), `class` (extra utility classes), `icon` (Font Awesome class string), and `iconPosition` (`left` or `right`). --}}
@props([
    'type' => 'button',
    'variant' => 'primary',
    'size' => 'md',
    'class' => '',
    'icon' => null,
    'iconPosition' => 'left'
])

@php
// Shared layout, typography, transition, and accessible keyboard focus ring classes for all button variants.
$baseClass = 'inline-flex items-center justify-center font-medium rounded-lg transition-colors duration-200 focus:outline-none focus:ring-2 focus:ring-offset-2';

// Map semantic `$variant` prop values to background, text, border, hover, and focus-ring classes.
$variantClass = match($variant) {
    // Primary BDES blue CTA button (submit, create, save).
    'primary' => 'bg-[#2563EB] text-white hover:bg-blue-700 focus:ring-blue-500 shadow-sm',
    // Neutral white bordered button (commonly used for Cancel/Close modal buttons, detected by `resources/js/app.js` modal cancel handler).
    'secondary' => 'bg-white border border-[#E5E7EB] text-[#1F2937] hover:bg-[#FAFAF9] focus:ring-gray-300',
    // Red destructive action button.
    'danger' => 'bg-[#DC2626] text-white hover:bg-red-700 focus:ring-red-500 shadow-sm',
    // Green confirmation/approval action button.
    'success' => 'bg-[#2E7D32] text-white hover:bg-green-700 focus:ring-green-500 shadow-sm',
    // Amber warning/caution action button.
    'warning' => 'bg-[#F59E0B] text-white hover:bg-amber-600 focus:ring-yellow-500 shadow-sm',
    // Transparent button with blue outline for secondary prominent actions.
    'outline' => 'border-2 border-[#2563EB] text-[#2563EB] hover:bg-blue-50 focus:ring-blue-500',
    // Borderless subtle button for toolbar or inline icon actions.
    'ghost' => 'text-[#6B7280] hover:bg-gray-100 focus:ring-gray-300',
    // Fallback to primary blue styling when an unrecognized variant is given.
    default => 'bg-[#2563EB] text-white hover:bg-blue-700 focus:ring-blue-500 shadow-sm'
};

// Map `$size` prop values to padding, font size, and icon-to-label gap spacing.
$sizeClass = match($size) {
    // Compact button for modals, filters, and table toolbars.
    'sm' => 'px-3 py-1.5 text-sm gap-2',
    // Default medium button for general forms and actions.
    'md' => 'px-4 py-2 text-base gap-2',
    // Large prominent CTA button.
    'lg' => 'px-6 py-3 text-lg gap-3',
    // Fallback to medium sizing.
    default => 'px-4 py-2 text-base gap-2'
};
@endphp

{{-- Native HTML `<button>` element receiving the resolved classes plus any extra attributes (e.g., `onclick`, `disabled`, `x-on:click`, `data-*`). --}}
<button 
    type="{{ $type }}" 
    class="{{ $baseClass }} {{ $variantClass }} {{ $sizeClass }} {{ $class }}"
    {{ $attributes }}
>
    {{-- Render optional leading Font Awesome icon before the label when `iconPosition` is `'left'` (default). --}}
    @if($icon && $iconPosition === 'left')
        {{-- Icon element styled with the caller-supplied Font Awesome classes (e.g., `fas fa-plus`). --}}
        <i class="{{ $icon }}"></i>
    @endif
    {{-- Wraps the button's text/slot content so flex `gap-*` cleanly separates icon and label. --}}
    <span>{{ $slot }}</span>
    {{-- Render optional trailing Font Awesome icon after the label when `iconPosition` is `'right'`. --}}
    @if($icon && $iconPosition === 'right')
        {{-- Trailing icon element styled with the caller-supplied Font Awesome classes. --}}
        <i class="{{ $icon }}"></i>
    @endif
</button>
