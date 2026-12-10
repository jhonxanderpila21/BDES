{{-- Reusable form field wrapper (<x-form-group>) used inside add/edit modals (e.g. users, locations, _add_asset_modal) --}}
{{-- Declare component props: label text, required asterisk flag, validation error message, helper text, and wrapper CSS classes --}}
@props([
    'label' => '',
    'required' => false,
    'error' => null,
    'helper' => null,
    'class' => ''
])

{{-- Outer field container with bottom margin and any caller-provided utility classes --}}
<div class="mb-4 {{ $class }}">
    {{-- Render the field label only when a non-empty $label prop is passed --}}
    @if($label)
        {{-- Styled block label above the slotted input/select/textarea --}}
        <label class="block text-sm font-medium text-gray-700 mb-2">
            {{-- Output the label string --}}
            {{ $label }}
            {{-- Append a red asterisk indicator when $required is true --}}
            @if($required)
                <span class="text-red-500">*</span>
            @endif
        </label>
    @endif

    {{-- Render the slotted form control(s) supplied by the parent view --}}
    {{ $slot }}

    {{-- Render an inline error message below the control when $error is provided --}}
    @if($error)
        {{-- Red error text row with Font Awesome exclamation icon --}}
        <p class="mt-1 text-sm text-red-600 flex items-center gap-1">
            {{-- Warning icon next to the validation message --}}
            <i class="fas fa-exclamation-circle"></i>
            {{-- Output the validation error string --}}
            {{ $error }}
        </p>
    @endif

    {{-- Render optional muted helper text beneath the field when $helper is provided --}}
    @if($helper)
        <p class="mt-1 text-sm text-gray-500">{{ $helper }}</p>
    @endif
</div>
