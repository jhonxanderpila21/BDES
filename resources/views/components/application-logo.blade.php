{{-- Application Logo Component (`<x-application-logo>`): renders the circular BDES emblem image. --}}
{{-- Connected views: included in `resources/views/layouts/navigation.blade.php` inside the `route('dashboard')` navbar link; asset lives at `public/images/bdes-logo.png` and fallback alt text reads `config/app.php` (`app.name`). --}}
{{-- `$attributes->merge(...)` lets callers override or append sizing/layout classes (e.g., `h-9 w-9` in the header) while defaulting to `h-10 w-10 rounded-full object-cover aspect-square shadow-sm`. --}}
<img src="{{ asset('images/bdes-logo.png') }}" alt="{{ config('app.name', 'BDES') }}" {{ $attributes->merge(['class' => 'h-10 w-10 rounded-full object-cover aspect-square shadow-sm']) }} />
