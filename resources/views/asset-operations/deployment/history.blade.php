@extends('layouts.admin')

@section('title', 'Deployment & Return History - BDES')

@section('content')
@php
    $isReadOnlyStaff = auth()->user()?->isViewer() || auth()->user()?->hasRole('viewer', 'staff');
@endphp

<div class="space-y-6">
    {{-- Page Header --}}
    <x-page-header
        title="Deployment & Return History"
        subtitle="Chronological log of all equipment dispatches, field returns, post-operation conditions, and live registry availability."
        icon="fas fa-clock-rotate-left"
        :is-read-only-staff="$isReadOnlyStaff"
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Asset Operations', 'url' => route('deployment.index')],
            ['label' => 'Deployment & Return History']
        ]"
    >
        <x-slot:actions>
            <a href="{{ route('deployment.index') }}"
               class="inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-blue-600 text-white rounded-xl hover:bg-blue-700 transition-colors font-medium text-sm shadow-sm">
                <i class="fas fa-truck-ramp-box"></i>
                <span>Manage Deployments &amp; Returns</span>
            </a>
        </x-slot:actions>
    </x-page-header>

    {{-- KPI Summary Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <x-kpi-card
            title="Total History Logs"
            :value="number_format($summary['total_events'])"
            subtitle="All deployment & return events"
            icon="fas fa-clock-rotate-left"
            color="blue"
            :active="$eventType === 'all' && !request()->anyFilled(['search', 'date_from', 'date_to'])"
            :href="route('deployment.history')"
            tooltip="Show all history logs"
        />
        <x-kpi-card
            title="Deployments Logged"
            :value="number_format($summary['deployments'])"
            subtitle="Equipment dispatched to field"
            icon="fas fa-truck-fast"
            color="indigo"
            :active="$eventType === 'deployed'"
            :href="route('deployment.history', ['event_type' => 'deployed'])"
            tooltip="Filter by deployments"
        />
        <x-kpi-card
            title="Returns Logged"
            :value="number_format($summary['returns'])"
            subtitle="Equipment returned to station"
            icon="fas fa-circle-check"
            color="emerald"
            :active="$eventType === 'returned'"
            :href="route('deployment.history', ['event_type' => 'returned'])"
            tooltip="Filter by returns"
        />
        <x-kpi-card
            title="Overdue Active"
            :value="number_format($summary['overdue'])"
            subtitle="Past expected return date"
            icon="fas fa-triangle-exclamation"
            color="rose"
            :active="$eventType === 'overdue'"
            :href="route('deployment.history', ['event_type' => 'overdue'])"
            tooltip="Filter by overdue deployments"
        />
    </div>

    {{-- Filter Bar --}}
    <form method="GET" action="{{ route('deployment.history') }}" class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm flex flex-col lg:flex-row flex-wrap gap-3 items-stretch lg:items-center">
        <div class="flex-1 min-w-[240px]">
            <div class="relative">
                <i class="fas fa-search absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
                <input
                    type="text"
                    name="search"
                    value="{{ request('search') }}"
                    placeholder="Search equipment name, SKU code, borrower, destination, or officer..."
                    class="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 focus:outline-none"
                >
            </div>
        </div>

        <select name="event_type" onchange="this.form.submit()" class="px-3.5 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:ring-2 focus:ring-blue-500 focus:outline-none">
            <option value="all" {{ $eventType === 'all' ? 'selected' : '' }}>All Activity Types</option>
            <option value="deployed" {{ $eventType === 'deployed' ? 'selected' : '' }}>Deployed Only</option>
            <option value="returned" {{ $eventType === 'returned' ? 'selected' : '' }}>Returned Only</option>
            <option value="overdue" {{ $eventType === 'overdue' ? 'selected' : '' }}>Overdue Returns</option>
        </select>

        <div class="flex items-center gap-2">
            <span class="text-xs font-semibold text-gray-500 uppercase tracking-wide whitespace-nowrap">From</span>
            <input
                type="date"
                name="date_from"
                value="{{ request('date_from') }}"
                onchange="this.form.submit()"
                class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:ring-2 focus:ring-blue-500 focus:outline-none"
                title="From Date"
            >
        </div>

        <div class="flex items-center gap-2">
            <span class="text-xs font-semibold text-gray-500 uppercase tracking-wide whitespace-nowrap">To</span>
            <input
                type="date"
                name="date_to"
                value="{{ request('date_to') }}"
                onchange="this.form.submit()"
                class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:ring-2 focus:ring-blue-500 focus:outline-none"
                title="To Date"
            >
        </div>

        <div class="flex items-center gap-2">
            <button type="submit" class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold transition-colors shadow-xs">
                <i class="fas fa-magnifying-glass text-xs"></i>
                <span>Apply</span>
            </button>

            @if(request()->anyFilled(['search', 'date_from', 'date_to']) || $eventType !== 'all')
                <a href="{{ route('deployment.history') }}" class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 rounded-lg text-sm font-semibold transition-colors">
                    <i class="fas fa-rotate-left text-xs"></i>
                    <span>Reset</span>
                </a>
            @endif
        </div>
    </form>

    {{-- Chronological History Table --}}
    <x-card title="Activity Log" subtitle="Newest deployments and returns appear first" icon="fas fa-list-ul">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead class="bg-gray-50 border-b border-gray-200 text-xs font-bold uppercase tracking-wider text-gray-700">
                    <tr>
                        <th class="px-5 py-3.5 text-left whitespace-nowrap">Date &amp; Time</th>
                        <th class="px-5 py-3.5 text-center whitespace-nowrap">Event</th>
                        <th class="px-5 py-3.5 text-left">Equipment</th>
                        <th class="px-5 py-3.5 text-left">Custody &amp; Destination</th>
                        <th class="px-5 py-3.5 text-left whitespace-nowrap">Condition</th>
                        <th class="px-5 py-3.5 text-center whitespace-nowrap">Registry Availability</th>
                        <th class="px-5 py-3.5 text-right whitespace-nowrap">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 bg-white">
                    @forelse($history as $entry)
                        @php
                            $asset = $entry['asset'];
                            $isReturn = $entry['event_type'] === 'returned';
                            $assetStatus = $asset?->status ?? 'unknown';
                        @endphp
                        <tr class="hover:bg-blue-50/40 transition-colors">
                            {{-- 1. Date & Time --}}
                            <td class="px-5 py-4 align-middle whitespace-nowrap">
                                <div class="font-semibold text-gray-900">
                                    {{ \Carbon\Carbon::parse($entry['operation_date'])->format('M d, Y') }}
                                </div>
                                <div class="text-xs text-gray-500 mt-0.5">
                                    {{ $entry['logged_at']->diffForHumans() }}
                                </div>
                                @if(!$isReturn && $entry['expected_return'])
                                    <div class="text-[11px] {{ $entry['is_overdue'] ? 'text-rose-600 font-semibold' : 'text-gray-400' }} mt-0.5">
                                        Due: {{ \Carbon\Carbon::parse($entry['expected_return'])->format('M d, Y') }}
                                    </div>
                                @endif
                            </td>

                            {{-- 2. Event Type --}}
                            <td class="px-5 py-4 align-middle text-center whitespace-nowrap">
                                @if($isReturn)
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        <i class="fas fa-rotate-left text-[10px]"></i>
                                        Returned
                                    </span>
                                @else
                                    <div class="inline-flex flex-col items-center gap-1">
                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200">
                                            <i class="fas fa-truck-fast text-[10px]"></i>
                                            Deployed
                                        </span>
                                        @if($entry['is_overdue'])
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                                <i class="fas fa-circle-exclamation text-[9px]"></i> Overdue
                                            </span>
                                        @endif
                                    </div>
                                @endif
                            </td>

                            {{-- 3. Equipment --}}
                            <td class="px-5 py-4 align-middle">
                                <div class="flex items-center gap-3 min-w-[200px]">
                                    <div class="w-9 h-9 rounded-lg {{ $isReturn ? 'bg-emerald-50 text-emerald-600' : 'bg-blue-50 text-blue-600' }} flex items-center justify-center shrink-0">
                                        <i class="fas fa-box text-sm"></i>
                                    </div>
                                    <div class="min-w-0">
                                        <div class="font-semibold text-gray-900 truncate max-w-[220px]" title="{{ $asset?->name ?? 'Deleted Asset' }}">
                                            {{ $asset?->name ?? 'Deleted Asset' }}
                                        </div>
                                        <div class="text-xs text-gray-500 mt-0.5 flex items-center gap-1.5">
                                            <span class="font-mono font-semibold text-gray-700">{{ $asset?->code ?? '—' }}</span>
                                            @if($asset?->category?->name)
                                                <span class="text-gray-300">&bull;</span>
                                                <span class="truncate max-w-[140px]">{{ $asset->category->name }}</span>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </td>

                            {{-- 4. Custody & Destination --}}
                            <td class="px-5 py-4 align-middle">
                                <div class="min-w-[210px] max-w-[280px]">
                                    <div class="font-semibold text-gray-900 truncate" title="{{ $entry['destination'] }}">
                                        <i class="fas fa-location-dot text-gray-400 mr-1 text-xs"></i>{{ $entry['destination'] ?: '—' }}
                                    </div>
                                    <div class="text-xs text-gray-600 mt-0.5 truncate">
                                        <span class="text-gray-400">{{ $entry['person_label'] }}:</span>
                                        <span class="font-medium text-gray-800">{{ $entry['person_name'] }}</span>
                                    </div>
                                    @if($entry['officer_name'])
                                        <div class="text-[11px] text-gray-400 mt-0.5 truncate">
                                            {{ $entry['officer_label'] }}: {{ $entry['officer_name'] }}
                                        </div>
                                    @endif
                                    @if($entry['location_note'])
                                        <div class="text-[11px] text-gray-500 mt-0.5 truncate" title="{{ $entry['location_note'] }}">
                                            {{ $entry['location_note'] }}
                                        </div>
                                    @endif
                                </div>
                            </td>

                            {{-- 5. Condition --}}
                            <td class="px-5 py-4 align-middle whitespace-nowrap">
                                @if($isReturn)
                                    <div class="inline-flex items-center gap-1.5 text-xs">
                                        @if($entry['condition_before'])
                                            <span class="px-2 py-0.5 rounded-md bg-gray-100 text-gray-700 font-medium capitalize">
                                                {{ $entry['condition_before'] }}
                                            </span>
                                            <i class="fas fa-arrow-right text-gray-400 text-[10px]"></i>
                                        @endif
                                        <span class="px-2.5 py-0.5 rounded-md font-semibold capitalize {{ in_array(strtolower($entry['condition_after'] ?? ''), ['poor', 'damaged']) ? 'bg-rose-50 text-rose-700 border border-rose-200' : (strtolower($entry['condition_after'] ?? '') === 'fair' ? 'bg-amber-50 text-amber-700 border border-amber-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200') }}">
                                            {{ $entry['condition_after'] ?: 'Good' }}
                                        </span>
                                    </div>
                                    @if($entry['damage_notes'])
                                        <div class="text-[11px] text-rose-600 mt-1 max-w-[180px] truncate" title="{{ $entry['damage_notes'] }}">
                                            <i class="fas fa-circle-exclamation mr-1"></i>{{ $entry['damage_notes'] }}
                                        </div>
                                    @endif
                                @else
                                    <span class="px-2.5 py-0.5 rounded-md bg-gray-100 text-gray-700 text-xs font-medium capitalize">
                                        {{ $entry['condition_before'] ?: ($asset?->condition ?: 'Good') }}
                                    </span>
                                @endif
                            </td>

                            {{-- 6. Registry Availability --}}
                            <td class="px-5 py-4 align-middle text-center whitespace-nowrap">
                                @if($assetStatus === 'available')
                                    <x-badge variant="success" size="sm">
                                        <i class="fas fa-check mr-1 text-[10px]"></i> Available
                                    </x-badge>
                                @elseif($assetStatus === 'deployed')
                                    <x-badge variant="info" size="sm">
                                        Deployed in Field
                                    </x-badge>
                                @elseif($assetStatus === 'under_maintenance')
                                    <x-badge variant="warning" size="sm">
                                        Under Maintenance
                                    </x-badge>
                                @elseif($assetStatus === 'out_of_service')
                                    <x-badge variant="danger" size="sm">
                                        Out of Service
                                    </x-badge>
                                @else
                                    <x-badge variant="secondary" size="sm">
                                        {{ ucfirst(str_replace('_', ' ', $assetStatus)) }}
                                    </x-badge>
                                @endif
                            </td>

                            {{-- 7. Action --}}
                            <td class="px-5 py-4 align-middle text-right whitespace-nowrap">
                                @if($entry['asset_id'])
                                    <a href="{{ route('assets.show', $entry['asset_id']) }}"
                                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold text-blue-700 bg-blue-50 hover:bg-blue-100 border border-blue-100 transition-colors"
                                       title="View Asset Profile in Registry">
                                        <i class="fas fa-eye text-[11px]"></i>
                                        <span>Asset</span>
                                    </a>
                                @else
                                    <span class="text-xs text-gray-400">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center">
                                <x-empty-state
                                    icon="fas fa-clock-rotate-left"
                                    title="No deployment or return history found"
                                    description="New deployments and equipment returns will automatically appear here as they happen."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($history->hasPages())
            <div class="px-5 py-4 border-t border-gray-100 bg-gray-50/50">
                {{ $history->links() }}
            </div>
        @endif
    </x-card>
</div>
@endsection
