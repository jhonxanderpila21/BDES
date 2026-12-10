{{-- Laravel Breeze form label component (<x-input-label>) used across auth forms and profile partials (update-profile-information-form, update-password-form, delete-user-form) --}}
{{-- Accept optional $value prop for the label text; falls back to the component's default slot if omitted --}}
@props(['value'])

{{-- Label element forwarding HTML attributes (such as `for`) and merging default label typography classes --}}
<label {{ $attributes->merge(['class' => 'block font-medium text-sm text-gray-700']) }}>
    {{-- Display the $value prop when provided, otherwise render inner slot content --}}
    {{ $value ?? $slot }}
</label>
