{{-- Laravel Breeze validation error list component (<x-input-error>) used in auth views (login, register, reset-password, verify-otp) and profile partials --}}
{{-- Expect $messages array/iterable from $errors->get('field') or a named error bag --}}
@props(['messages'])

{{-- Only render the error list container when at least one message is present --}}
@if ($messages)
    {{-- Unordered list merging caller attributes (e.g., margin or alignment classes) with default red error styling --}}
    <ul {{ $attributes->merge(['class' => 'text-sm text-red-600 space-y-1']) }}>
        {{-- Cast $messages to an array so single strings and arrays are handled uniformly --}}
        @foreach ((array) $messages as $message)
            {{-- Render each validation error message as a list item --}}
            <li>{{ $message }}</li>
        @endforeach
    </ul>
@endif
