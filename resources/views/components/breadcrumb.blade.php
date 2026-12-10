{{-- Breadcrumb Navigation Component (`<x-breadcrumb>`): renders a horizontal trail of linked parent pages and the current page label. --}}
{{-- Connected views: embedded automatically by `resources/views/components/page-header.blade.php` (via `:items="$breadcrumbs"`) and used directly in `asset-management/assets/show.blade.php`, `asset-operations/reported-assets/show.blade.php`, and `profile/edit.blade.php`. --}}
{{-- Accepts `items`, an ordered array of associative arrays where each entry has `'label'` and an optional `'url'` (typically generated via `route(...)`). --}}
@props([
    'items' => []
])

{{-- Accessible `<nav>` landmark identifying this list as breadcrumb navigation. --}}
<nav aria-label="Breadcrumb" class="flex items-center gap-2">
    {{-- Ordered list preserving hierarchical navigation order from root (e.g., Dashboard) to current resource. --}}
    <ol class="flex items-center gap-2 text-[14px]">
        {{-- Iterate over each breadcrumb entry along with its zero-based `$index` to determine whether a trailing separator is needed. --}}
        @foreach($items as $index => $item)
            {{-- Individual breadcrumb step item. --}}
            <li>
                {{-- When `'url'` is provided, render an interactive link back to that parent route; otherwise render plain muted text for the active/current page. --}}
                @if(isset($item['url']))
                    {{-- Navigable ancestor link styled in blue with hover darkening. --}}
                    <a href="{{ $item['url'] }}" class="text-blue-600 hover:text-blue-800 font-medium transition-colors">
                        {{-- Display label for the ancestor route. --}}
                        {{ $item['label'] }}
                    </a>
                @else
                    {{-- Current/terminal breadcrumb label without a clickable link. --}}
                    <span class="text-gray-600 font-medium">{{ $item['label'] }}</span>
                @endif
            </li>
            {{-- Insert a chevron separator after every item except the final entry in `$items`. --}}
            @if($index < count($items) - 1)
                {{-- Visual separator item between consecutive breadcrumb steps. --}}
                <li class="text-gray-400">
                    {{-- Font Awesome chevron-right icon loaded by the admin layout. --}}
                    <i class="fas fa-chevron-right text-xs"></i>
                </li>
            @endif
        @endforeach
    </ol>
</nav>
