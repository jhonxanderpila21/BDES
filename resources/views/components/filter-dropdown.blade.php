{{-- Reusable Alpine.js checkbox filter dropdown component (<x-filter-dropdown>) --}}
{{-- Declare component props: button label, key => label options array, and optional button CSS classes --}}
@props([
    'label' => 'Filter',
    'options' => [],
    'class' => ''
])

{{-- Root relative wrapper initialized with Alpine.js open state; closes on outside click or Escape key and forwards extra Blade attributes --}}
<div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false" {{ $attributes }}>
    {{-- Trigger button that toggles dropdown visibility and updates ARIA expanded state --}}
    <button
        type="button"
        @click="open = !open"
        :aria-expanded="open"
        aria-haspopup="true"
        class="flex items-center gap-2 px-4 py-2 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors {{ $class }}"
    >
        {{-- Display the dropdown trigger label --}}
        <span>{{ $label }}</span>
        {{-- Chevron indicator that rotates 180 degrees via Alpine class binding while open --}}
        <i class="fas fa-chevron-down text-xs transition-transform" :class="{'rotate-180': open}"></i>
    </button>

    {{-- Floating dropdown panel controlled by Alpine x-show, hidden before hydration (x-cloak), with smooth transition --}}
    <div
        x-show="open"
        x-cloak
        x-transition
        class="absolute top-full left-0 mt-1 bg-white border border-gray-300 rounded-lg shadow-lg z-50 min-w-48"
    >
        {{-- Inner padding container holding the list of filter checkbox options --}}
        <div class="p-4">
            {{-- Iterate over the associative $options prop ($optionValue => $optionLabel) --}}
            @foreach($options as $optionValue => $optionLabel)
                {{-- Clickable row label wrapping each checkbox and its text --}}
                <label class="flex items-center gap-2 py-2 cursor-pointer hover:bg-gray-50 rounded px-2">
                    {{-- Checkbox input holding the option's underlying filter value --}}
                    <input type="checkbox" class="w-4 h-4 text-blue-600 rounded" value="{{ $optionValue }}">
                    {{-- Human-readable label for this filter option --}}
                    <span class="text-sm text-gray-700">{{ $optionLabel }}</span>
                </label>
            @endforeach
        </div>
    </div>
</div>
