@extends('layouts.admin')

@section('title', 'Asset Components - BDES')

@section('content')
@php
    $isReadOnlyStaff = auth()->user()?->isViewer() || auth()->user()?->hasRole('viewer', 'staff');
@endphp

    {{-- Page Header --}}
    <x-page-header 
        title="Asset Components"
        icon="fas fa-puzzle-piece"
        subtitle="Track and manage equipment components"
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Asset Management'],
            ['label' => 'Asset Components']
        ]"
    >
        @if(!$isReadOnlyStaff)
            <x-slot:actions>
                <button onclick="openAddAttachmentModal()" class="inline-flex items-center gap-2 px-5 py-2.5 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors font-medium text-sm shadow-sm">
                    <i class="fas fa-plus"></i>
                    Add Component
                </button>
            </x-slot:actions>
        @endif
    </x-page-header>

    {{-- High-Level KPI Summary Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
        <x-kpi-card 
            title="Total Components" 
            :value="$metrics['total_components']" 
            icon="fas fa-puzzle-piece" 
            color="blue" 
            subtitle="Total registered components" 
            :href="route('attachments.index')" 
            :active="!request()->anyFilled(['status', 'search', 'condition', 'asset_id'])"
            tooltip="Show all components"
        />
        <x-kpi-card 
            title="Units in Stock" 
            :value="$metrics['total_available_units']" 
            icon="fas fa-boxes-stacked" 
            color="indigo" 
            subtitle="Items currently in stock" 
            :href="route('attachments.index', ['status' => 'Available', 'sort_by' => 'quantity', 'sort_dir' => 'desc'])"
            :active="request('status') === 'Available' && request('sort_by') === 'quantity'"
            tooltip="Filter and sort by units in stock"
        />
        <x-kpi-card 
            title="Available In-Service" 
            :value="$metrics['available_components'] ?? 0" 
            icon="fas fa-check-circle" 
            color="emerald" 
            subtitle="Ready to use" 
            :href="route('attachments.index', ['status' => 'Available'])"
            :active="request('status') === 'Available' && request('sort_by') !== 'quantity'"
            tooltip="Filter by available in-service"
        />
        <x-kpi-card 
            title="Not Available" 
            :value="max(0, ($metrics['total_components'] ?? 0) - ($metrics['available_components'] ?? 0))" 
            icon="fas fa-circle-xmark" 
            color="rose" 
            subtitle="Out of stock / inactive" 
            :href="route('attachments.index', ['status' => 'Not Available'])"
            :active="request('status') === 'Not Available'"
            tooltip="Filter by unavailable components"
        />
    </div>

    {{-- Filters & Search --}}
    <x-card class="mb-6 overflow-visible">
    <form action="{{ route('attachments.index') }}" method="GET" class="flex flex-col md:flex-row gap-3">
        <div class="flex-1">
            <input 
                type="text" 
                name="search" 
                value="{{ request('search') }}" 
                placeholder="Search component code, name, or linked asset..."
                class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
            >
        </div>

        <select name="condition" onchange="this.form.submit()" class="pl-3 pr-9 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
            <option value="">All Conditions</option>
            @foreach(['fair' => 'Fair', 'good' => 'Good', 'poor' => 'Poor'] as $key => $label)
                <option value="{{ $key }}" {{ request('condition') === $key ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>

        <select name="asset_id" onchange="this.form.submit()" class="pl-3 pr-9 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
            <option value="">All Linked Assets</option>
            @foreach($assets as $asset)
                <option value="{{ $asset->id }}" {{ request('asset_id') == $asset->id ? 'selected' : '' }}>
                    {{ $asset->code }} — {{ $asset->name }}
                </option>
            @endforeach
        </select>

        <select name="sort_by" onchange="this.form.submit()" class="pl-3 pr-9 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
            <option value="id" {{ request('sort_by') === 'id' || !request('sort_by') ? 'selected' : '' }}>Sort: Default</option>
            <option value="code" {{ request('sort_by') === 'code' ? 'selected' : '' }}>Sort: Component Code</option>
            <option value="name" {{ request('sort_by') === 'name' ? 'selected' : '' }}>Sort: Component Name</option>
            <option value="condition" {{ request('sort_by') === 'condition' ? 'selected' : '' }}>Sort: Condition</option>
        </select>

        @if(request()->hasAny(['search', 'type', 'condition', 'status', 'asset_id', 'sort_by']))
            <a href="{{ route('attachments.index') }}" class="px-4 py-2 bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 rounded-lg text-sm font-semibold inline-flex items-center transition-colors shadow-xs">
                Reset
            </a>
        @endif
    </form>
    </x-card>

    {{-- Components Table --}}
    <x-card :padding="false">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">Component Code</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">Component Name</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">Linked Asset</th>
                        <th class="px-6 py-3 text-center text-xs font-semibold text-gray-700 uppercase tracking-wider">Status</th>
                        <th class="px-6 py-3 text-center text-xs font-semibold text-gray-700 uppercase tracking-wider">Condition</th>
                        @if(!$isReadOnlyStaff)
                            <th class="px-6 py-3 text-right text-xs font-semibold text-gray-700 uppercase tracking-wider">Actions</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($items as $item)
                        <tr class="hover:bg-blue-50/40 transition-colors cursor-pointer group" onclick="openViewAttachmentModal({{ json_encode($item) }}, '{{ addslashes($item->asset->name ?? '') }}', '{{ addslashes($item->asset->code ?? '') }}');" title="Quick View">
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="font-mono text-xs font-bold text-blue-700 bg-blue-50 group-hover:bg-blue-100 border border-blue-200 px-2.5 py-1 rounded-lg transition-colors">
                                    {{ $item->code ?? '—' }}
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="flex items-center gap-2.5">
                                    <i class="fas fa-puzzle-piece text-blue-500 text-sm group-hover:scale-110 transition-transform"></i>
                                    <div>
                                        <p class="text-sm font-semibold text-gray-900 group-hover:text-blue-600 transition-colors">{{ $item->name }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if($item->asset)
                                    @if($isReadOnlyStaff)
                                        <div>
                                            <p class="text-sm font-medium text-gray-800">{{ $item->asset->name }}</p>
                                            <p class="text-xs font-mono text-gray-500">{{ $item->asset->code }}</p>
                                        </div>
                                    @else
                                        <a href="{{ route('assets.show', $item->asset) }}" class="group block hover:text-blue-600">
                                            <p class="text-sm font-medium text-gray-800 group-hover:text-blue-600">{{ $item->asset->name }}</p>
                                            <p class="text-xs font-mono text-gray-500 group-hover:text-blue-600">{{ $item->asset->code }}</p>
                                        </a>
                                    @endif
                                @else
                                    <span class="text-xs text-gray-400 italic">Unassigned</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-center font-semibold text-sm">
                                @php
                                    $isUnavailableItem = in_array(strtolower($item->condition ?? 'good'), ['fair', 'poor'], true);
                                @endphp
                                @if($item->quantity > 0 && !$isUnavailableItem)
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        <i class="fas fa-check-circle text-[10px]"></i> Available
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded text-xs font-semibold bg-red-50 text-red-700 border border-red-200">
                                        <i class="fas fa-circle-xmark text-[10px]"></i> Not Available
                                    </span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                @php
                                    $rawCond = strtolower($item->condition ?? 'good');
                                    $cond = ($rawCond === 'excellent') ? 'good' : $rawCond;
                                    $condColor = match($cond) {
                                        'good' => 'success',
                                        'fair' => 'warning',
                                        'poor' => 'danger',
                                        default => 'secondary'
                                    };
                                @endphp
                                <x-badge variant="{{ $condColor }}" size="sm">{{ ucfirst($cond) }}</x-badge>
                            </td>
                            @if(!$isReadOnlyStaff)
                                <td class="px-6 py-4 whitespace-nowrap text-right text-sm">
                                    <div class="flex items-center justify-end gap-2" onclick="event.stopPropagation()">
                                        <button 
                                            type="button"
                                            onclick="event.stopPropagation(); openEditAttachmentModal({{ json_encode($item) }})" 
                                            class="p-1.5 rounded hover:bg-gray-100 text-amber-600 hover:text-amber-800 transition-colors" 
                                            title="Edit Component"
                                        >
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <form action="{{ route('attachments.destroy', $item) }}" method="POST" class="inline-block" onsubmit="return confirmSecureDelete(event, this, 'Component: {{ addslashes($item->name) }}', 'This component record will be removed from the system.');" onclick="event.stopPropagation()">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="p-1.5 rounded hover:bg-gray-100 text-red-600 hover:text-red-800 transition-colors" title="Delete Component">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $isReadOnlyStaff ? 5 : 6 }}" class="px-6 py-12 text-center">
                                <x-empty-state 
                                    icon="fas fa-puzzle-piece" 
                                    title="No components found" 
                                    :description="$isReadOnlyStaff ? 'No components matching the criteria were found.' : 'Click Add Component above to register equipment components.'" 
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-6 py-4 border-t border-gray-200">
            {{ $items->links() }}
        </div>
    </x-card>

    {{-- ========================================================================= --}}
    {{-- DETAILS MODAL: COMPONENT                                                  --}}
    {{-- ========================================================================= --}}
    
    {{-- Hidden compatibility element --}}
    <div id="attachment-details-modal" class="hidden"></div>

    {{-- Component Details Modal --}}
    <x-modal id="view-attachment-modal" title="Component Details" maxWidth="2xl">
        <div class="space-y-5">
            {{-- Header info --}}
            <div class="bg-blue-50/50 p-4 rounded-xl border border-blue-100">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <span id="dtl_attach_type" class="hidden"></span>
                        <span id="dtl_attach_code" class="inline-block font-mono text-xs font-bold text-blue-700 bg-white border border-blue-200 px-2 py-0.5 rounded-md mb-1">CMP-001</span>
                        <h3 id="dtl_attach_name" class="text-lg font-bold text-gray-900">Component Name</h3>
                    </div>
                    <div class="flex items-center gap-2">
                        <span id="dtl_attach_cond_badge"></span>
                        <span id="dtl_attach_status_badge"></span>
                    </div>
                </div>
            </div>

            {{-- Linked Asset Card --}}
            <div class="bg-gray-50 p-4 rounded-xl border border-gray-200 space-y-3">
                <h4 class="text-xs font-bold uppercase tracking-wider text-gray-600 flex items-center gap-2">
                    <i class="fas fa-link text-blue-600"></i>
                    <span>Assigned Asset</span>
                </h4>
                <div id="dtl_attach_asset_box" class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-white p-3 rounded-lg border border-gray-200">
                    <div class="flex items-center gap-3">
                        <span class="w-9 h-9 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center font-bold text-xs">
                            <i class="fas fa-boxes-stacked"></i>
                        </span>
                        <div>
                            <span id="dtl_attach_asset_code" class="font-mono text-xs font-bold text-blue-700 bg-blue-50 px-1.5 py-0.5 rounded">CODE</span>
                            <span id="dtl_attach_asset_name" class="font-semibold text-gray-900 text-sm ml-1">Asset Name</span>
                        </div>
                    </div>
                    <a id="dtl_attach_asset_link" href="#" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-50 hover:bg-blue-100 text-blue-700 rounded-lg text-xs font-semibold border border-blue-200 transition-colors">
                        <i class="fas fa-arrow-up-right-from-square text-[10px]"></i>
                        <span>View Asset</span>
                    </a>
                </div>
            </div>

            {{-- Grid specs --}}
            <div class="grid grid-cols-1 gap-4">
                <div class="bg-gray-50 p-3.5 rounded-xl border border-gray-100">
                    <span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block">Quantity in Stock</span>
                    <span id="dtl_attach_quantity" class="text-base font-bold text-gray-900 block mt-0.5">1</span>
                </div>
                <span id="dtl_attach_unit_cost" class="hidden"></span>
            </div>

            {{-- Actions --}}
            <div class="flex flex-col sm:flex-row items-center justify-between gap-3 pt-3 border-t border-gray-100">
                @if(!$isReadOnlyStaff)
                <button type="button" id="dtl_attach_edit_btn" class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 bg-amber-50 hover:bg-amber-100 text-amber-700 rounded-xl text-xs font-bold border border-amber-200 transition-colors">
                    <i class="fas fa-edit"></i>
                    <span>Edit Component</span>
                </button>
                @endif
                <button type="button" onclick="window.closeModal('view-attachment-modal'); window.closeModal('attachment-details-modal');" class="w-full sm:w-auto px-5 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-medium transition-colors">
                    Close
                </button>
            </div>
        </div>
    </x-modal>

    @if(!$isReadOnlyStaff)
        {{-- ========================================================================= --}}
        {{-- MODALS: COMPONENTS (ADMIN / INVENTORY OFFICER ONLY)                       --}}
        {{-- ========================================================================= --}}
        {{-- Add Component Modal --}}
        <x-modal id="add-attachment-modal" title="Add Component">
            <form
                action="{{ route('attachments.store') }}"
                method="POST"
                enctype="multipart/form-data"
                class="space-y-4"
                x-data="{
                    qty: 1,
                    compName: '',
                    assetId: '',
                    existingMax: @js($existingComponentMax ?? []),
                    get prefix() {
                        const t = this.compName.trim().toLowerCase();
                        if (!t) return 'CMP';
                        if (t.includes('charger')) return 'CHG';
                        if (t.includes('hose peed')) return 'HP';
                        if (t.includes('fire hose')) return 'FH';
                        if (t.includes('spanner')) return 'SPN';
                        if (t.includes('yabie')) return 'YT';
                        if (t.includes('vice grip')) return 'VG';
                        if (t.includes('cutter plier')) return 'CP';
                        if (t.includes('electrical plier')) return 'EP';
                        if (t.includes('bull cutter')) return 'BC';
                        if (t.includes('chainsaw')) return 'CHN';
                        if (t.includes('machete') || t.includes('sundang')) return 'MCH';
                        if (t.includes('rope') || t.includes('pisi')) return 'ROP';
                        if (t.includes('jack')) return 'JCK';
                        if (t.includes('battery')) return 'BAT';
                        if (t.includes('extinguisher')) return 'FE';
                        if (t.includes('aed') || t.includes('electrode')) return 'AED';
                        if (t.includes('stretcher')) return 'STR';
                        if (t.includes('radio')) return 'RAD';
                        if (t.includes('megaphone')) return 'MEG';
                        if (t.includes('paddle') || t.includes('boat')) return 'BOT';
                        const cleaned = this.compName.replace(/[^a-zA-Z0-9\s]/g, '').trim();
                        const words = cleaned.split(/\s+/).filter(Boolean);
                        if (words.length >= 2) {
                            const skip = ['and','of','for','the','in','on','at','to','a','an'];
                            let init = '';
                            for (const w of words) {
                                if (!skip.includes(w.toLowerCase())) init += w[0].toUpperCase();
                                if (init.length >= 4) break;
                            }
                            if (init.length >= 2) return init;
                        }
                        return (words[0] ? words[0].substring(0, 3).toUpperCase() : 'CMP');
                    },
                    get nextNum() {
                        return (this.existingMax[this.prefix] || 0) + 1;
                    },
                    formatCode(n) {
                        return this.prefix + '-' + String(n).padStart(3, '0');
                    },
                    get previewCodes() {
                        const q = Math.max(1, Math.min(100, parseInt(this.qty) || 1));
                        const start = this.nextNum;
                        if (q === 1) return this.formatCode(start);
                        if (q <= 4) {
                            const list = [];
                            for (let i = 0; i < q; i++) list.push(this.formatCode(start + i));
                            return list.join(', ');
                        }
                        return this.formatCode(start) + ' to ' + this.formatCode(start + q - 1) + ' (' + q + ' codes)';
                    }
                }"
            >
                @csrf

                {{-- Automated Component Code Notice --}}
                <div class="p-3 bg-blue-50/80 border border-blue-200 rounded-lg text-xs text-blue-800 flex items-start gap-2.5">
                    <i class="fas fa-magic text-blue-600 mt-0.5 text-sm"></i>
                    <div>
                        <p class="font-semibold text-blue-900">Automated Component Code System</p>
                        <p class="text-blue-700 mt-0.5">
                            Each component unit is automatically assigned a unique sequential code:
                            <code class="bg-blue-100 px-1.5 py-0.5 rounded font-bold text-blue-900" x-text="previewCodes"></code>
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <x-form-group label="Component Code (Auto)">
                            <input type="text" readonly :value="previewCodes" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-xs font-mono font-bold text-blue-700 bg-gray-50 cursor-not-allowed">
                        </x-form-group>
                    </div>
                    <div class="md:col-span-2">
                        <x-form-group label="Component Name" required>
                            <input type="text" name="name" x-model="compName" placeholder="e.g., Heavy Duty Fire Hose (30m)" required class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </x-form-group>
                    </div>
                </div>

                <input type="hidden" name="type" value="Component">

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div class="md:col-span-2">
                        <x-form-group label="Linked Asset">
                            <select name="asset_id" x-model="assetId" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                                <option value="">-- Unassigned / General --</option>
                                @foreach($assets as $ast)
                                    <option value="{{ $ast->id }}" data-asset-type-id="{{ $ast->type_id }}">{{ $ast->code }} — {{ $ast->name }}</option>
                                @endforeach
                            </select>
                        </x-form-group>
                    </div>

                    <div>
                        <x-form-group label="Quantity" required>
                            <input type="number" min="1" max="100" name="quantity" x-model="qty" value="1" required class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <p class="text-[11px] text-gray-500 mt-1">Creates separate coded components.</p>
                        </x-form-group>
                    </div>
                </div>

                <input type="hidden" name="condition" value="good">

                <x-form-group label="Unit Cost (₱)">
                    <input type="number" step="0.01" min="0" name="unit_cost" placeholder="0.00" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </x-form-group>

                {{-- File / Photo / Receipt Input --}}
                <x-receipt-input label="Proof of Cost / Official Receipt (OR) / Invoice (Optional)" help="Upload official receipt, invoice, or purchase order as proof of cost (PDF, JPG, PNG, WEBP, up to 5 files, 5 MB each)." />

                <div class="flex gap-3 pt-4 border-t border-gray-200">
                    <x-button variant="primary" type="submit" class="flex-1">Create Component</x-button>
                    <x-button variant="secondary" type="button" onclick="window.closeModal('add-attachment-modal')" class="flex-1">Cancel</x-button>
                </div>
            </form>
        </x-modal>

        {{-- Edit Component Modal --}}
        <x-modal id="edit-attachment-modal" title="Edit Component">
            <form id="edit-attachment-form" method="POST" class="space-y-4">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <x-form-group label="Component Code">
                            <input type="text" id="edit_attach_code" readonly class="w-full px-4 py-2 border border-gray-200 rounded-lg text-sm font-mono font-bold text-blue-700 bg-gray-50 cursor-not-allowed">
                        </x-form-group>
                    </div>
                    <div class="md:col-span-2">
                        <x-form-group label="Component Name" required>
                            <input type="text" name="name" id="edit_attach_name" required class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </x-form-group>
                    </div>
                </div>

                <input type="hidden" name="type" id="edit_attach_type" value="Component">
                <input type="hidden" name="quantity" id="edit_attach_quantity" value="1">

                <x-form-group label="Linked Asset">
                    <select name="asset_id" id="edit_attach_asset_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="">-- Unassigned / General --</option>
                        @foreach($assets as $ast)
                            <option value="{{ $ast->id }}" data-asset-type-id="{{ $ast->type_id }}">{{ $ast->code }} — {{ $ast->name }}</option>
                        @endforeach
                    </select>
                </x-form-group>

                <x-form-group label="Condition" required>
                    <select name="condition" id="edit_attach_condition" required class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="good">Good</option>
                        <option value="fair">Fair</option>
                        <option value="poor">Poor</option>
                    </select>
                </x-form-group>

                <div class="flex gap-3 pt-4 border-t border-gray-200">
                    <x-button variant="primary" type="submit" class="flex-1">Save Changes</x-button>
                    <x-button variant="secondary" type="button" onclick="window.closeModal('edit-attachment-modal')" class="flex-1">Cancel</x-button>
                </div>
            </form>
        </x-modal>
    @endif

    @push('scripts')
        <script>
            // View Component Modal (Available for all roles)
            function openViewAttachmentModal(attachment, assetName, assetCode, typeName) {
                const codeEl = document.getElementById('dtl_attach_code');
                if (codeEl) codeEl.textContent = attachment.code || '—';
                document.getElementById('dtl_attach_name').textContent = attachment.name || 'Unnamed Component';
                document.getElementById('dtl_attach_type').textContent = attachment.type || 'General Component';
                
                const qty = parseInt(attachment.quantity || 0, 10);
                document.getElementById('dtl_attach_quantity').textContent = qty > 0 ? `${qty} unit(s)` : 'No Available';

                // Condition Badge
                let cond = (attachment.condition || 'good').toLowerCase();
                if (cond === 'excellent') cond = 'good';
                const condBadge = cond === 'good'
                    ? '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200">GOOD</span>'
                    : (cond === 'fair'
                        ? '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200">FAIR</span>'
                        : '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-rose-50 text-rose-800 border border-rose-200">POOR</span>');
                document.getElementById('dtl_attach_cond_badge').innerHTML = condBadge;

                // Status Badge
                if (qty > 0 && cond !== 'fair' && cond !== 'poor') {
                    document.getElementById('dtl_attach_status_badge').innerHTML = '<span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200"><i class="fas fa-check-circle text-[9px]"></i> Available</span>';
                } else {
                    document.getElementById('dtl_attach_status_badge').innerHTML = '<span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-red-50 text-red-700 border border-red-200"><i class="fas fa-circle-xmark text-[9px]"></i> Not Available</span>';
                }

                // Linked Asset
                const aName = assetName || (attachment.asset ? attachment.asset.name : '');
                const aCode = assetCode || (attachment.asset ? attachment.asset.code : '');
                const aId = attachment.asset_id || (attachment.asset ? attachment.asset.id : null);

                if (aName && aName.trim() !== '') {
                    document.getElementById('dtl_attach_asset_code').textContent = aCode || 'CODE';
                    document.getElementById('dtl_attach_asset_code').classList.remove('hidden');
                    document.getElementById('dtl_attach_asset_name').textContent = aName;
                    if (aId) {
                        document.getElementById('dtl_attach_asset_link').href = `/assets/${aId}`;
                        document.getElementById('dtl_attach_asset_link').classList.remove('hidden');
                    } else {
                        document.getElementById('dtl_attach_asset_link').classList.add('hidden');
                    }
                } else {
                    document.getElementById('dtl_attach_asset_code').textContent = '—';
                    document.getElementById('dtl_attach_asset_name').textContent = 'Not assigned to any asset';
                    document.getElementById('dtl_attach_asset_link').classList.add('hidden');
                }

                const unitCost = parseFloat(attachment.unit_cost || 0);
                const unitCostElem = document.getElementById('dtl_attach_unit_cost');
                if (unitCostElem) {
                    unitCostElem.textContent = unitCost > 0
                        ? '₱' + unitCost.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})
                        : '₱0.00';
                }

                @if(!$isReadOnlyStaff)
                const editBtn = document.getElementById('dtl_attach_edit_btn');
                if (editBtn) {
                    editBtn.onclick = function() {
                        window.closeModal('view-attachment-modal');
                        window.closeModal('attachment-details-modal');
                        openEditAttachmentModal(attachment);
                    };
                }
                @endif

                window.openModal('view-attachment-modal');
            }

            function openAttachmentDetailsModal(attachment) {
                openViewAttachmentModal(attachment);
            }

            @if(!$isReadOnlyStaff)
                // Modifying Modals (Admin and Inventory Officers only)
                function openAddAttachmentModal() {
                    window.openModal('add-attachment-modal');
                }

                function openEditAttachmentModal(attachment) {
                    const form = document.getElementById('edit-attachment-form');
                    form.action = `/attachments/${attachment.id}`;
                    const editCodeEl = document.getElementById('edit_attach_code');
                    if (editCodeEl) editCodeEl.value = attachment.code || '—';
                    document.getElementById('edit_attach_name').value = attachment.name || '';
                    document.getElementById('edit_attach_type').value = attachment.type || '';
                    const editAttachTypeEl = document.getElementById('edit_attach_asset_type_id');
                    if (editAttachTypeEl) editAttachTypeEl.value = attachment.asset_type_id || '';
                    document.getElementById('edit_attach_asset_id').value = attachment.asset_id || '';
                    document.getElementById('edit_attach_quantity').value = attachment.quantity || 1;
                    let editCond = (attachment.condition || 'good').toLowerCase();
                    if (editCond === 'excellent') editCond = 'good';
                    document.getElementById('edit_attach_condition').value = editCond;
                    window.openModal('edit-attachment-modal');
                }
            @endif
        </script>
    @endpush
@endsection
