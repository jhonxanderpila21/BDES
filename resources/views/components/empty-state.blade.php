{{-- Reusable empty-state placeholder (<x-empty-state>) used when lists or tables have no matching records (e.g. locations, expenses, users index views) --}}
{{-- Declare component props with defaults: Font Awesome icon class, heading text, descriptive message, and optional extra CSS classes --}}
@props([
    'icon' => 'fas fa-inbox',
    'title' => 'No data found',
    'message' => 'Start by adding your first item',
    'class' => ''
])

{{-- Centered vertical flex container with vertical padding and any caller-supplied utility classes --}}
<div class="flex flex-col items-center justify-center py-12 text-center {{ $class }}">
    {{-- Icon wrapper providing spacing below the empty-state glyph --}}
    <div class="mb-4">
        {{-- Render the Font Awesome icon passed via $icon (defaults to 'fas fa-inbox') in muted gray --}}
        <i class="{{ $icon }} text-6xl text-gray-300"></i>
    </div>
    {{-- Primary empty-state heading displaying the $title prop --}}
    <h3 class="text-xl font-semibold text-gray-900 mb-2">{{ $title }}</h3>
    {{-- Supporting explanation text displaying the $message prop constrained to a readable width --}}
    <p class="text-gray-600 mb-6 max-w-md">{{ $message }}</p>
    {{-- Optional default slot for caller-supplied action buttons or reset-filter links --}}
    {{ $slot }}
</div>
