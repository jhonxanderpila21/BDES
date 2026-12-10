{{-- Inherit the shared admin layout shell (resources/views/layouts/admin.blade.php) --}}
@extends('layouts.admin')

{{-- Set the browser tab title for the Roles & Permissions administration page --}}
@section('title', 'Roles & Permissions - BDES')

{{-- Main page content rendered inside layouts.admin --}}
@section('content')
    {{-- Page Header --}}
    {{-- Renders title, breadcrumbs (dashboard, roles), and a shortcut button to UserController@index --}}
    <x-page-header
        title="Role & Access Control"
        subtitle="Manage role-based access control permissions and operational system privileges."
        icon="fas fa-user-shield"
        :read-only-badge="false"
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Administration'],
            ['label' => 'Roles & Permissions']
        ]"
    >
        {{-- Header action slot linking administrators to user account management (users.index) --}}
        <x-slot:actions>
            {{-- Navigate to UserController@index to create, edit, or reassign user roles --}}
            <a href="{{ route('users.index') }}" class="flex items-center gap-2 px-5 py-2.5 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors font-medium text-sm">
                <i class="fas fa-users-cog"></i>
                Manage User Accounts
            </a>
        </x-slot:actions>
    </x-page-header>

    {{-- Information Alert --}}
    {{-- Explains the three RBAC roles enforced across Laravel Policies, Form Requests, and Middleware --}}
    <div class="mb-6 p-4 bg-blue-50 border border-blue-200 rounded-xl flex items-start gap-3">
        <i class="fas fa-shield-alt text-blue-600 text-lg mt-0.5"></i>
        <div class="text-xs text-blue-900 leading-relaxed">
            <strong class="font-semibold text-blue-950">BDES Role-Based Access Control (RBAC):</strong>
            The system employs 3 dedicated operational roles strictly governed by Laravel Policies, Form Requests, and Middleware: <strong>Admin</strong>, <strong>Inventory &amp; Maintenance</strong>, and <strong>Staff for Viewing</strong>.
        </div>
    </div>

    {{-- Define static role definitions, scope badges, and permission checklists for the RBAC matrix --}}
    @php
        // Catalog of the three BDES operational roles displayed in the table and Permissions modal.
        $rolesData = [
            // Full administrative privileges matching User::isAdmin() checks.
            [
                'key'         => 'administrator',
                'name'        => 'Admin',
                'badge'       => 'danger',
                'description' => 'Full administrative control, user account provisioning, system settings, asset retirement, and executive audit.',
                'scope'       => 'All Modules',
                'permissions' => [
                    'User Account Management (Create, Edit, Disable, Reset Password)',
                    'Asset Registry & Equipment Details (Full CRUD)',
                    'Asset Decommissioning & Retirement Authorization',
                    'Field Deployments & Return Inspections',
                    'Equipment Maintenance, Schedules & Inspections',
                    'Components & Parts, Needs & Consumables Tracking',
                    'COA Depreciation Tracking & Salvage Value Records',
                    'Reports Center & Audit Trail Oversight',
                    'Asset Location Management',
                ],
            ],
            // Unified operational role covering inventory, field deployments, and maintenance workflows.
            [
                'key'         => 'inventory_officer',
                'name'        => 'Inventory & Maintenance',
                'badge'       => 'warning',
                'description' => 'Unified field equipment operations, asset registry, deployments, return check-ins, components & parts, consumables replenishment, repair maintenance, preventive maintenance schedules, and physical inspections.',
                'scope'       => 'Inventory, Operations & Maintenance',
                'permissions' => [
                    'Asset Registry (Create, Edit, Philippine Standard Auto-Computation)',
                    'Field Deployments & Operations Tracking',
                    'Return Records & Return Inspection Processing',
                    'Components & Parts Stock Management',
                    'Operational Requirements & Consumables Refilling',
                    'Maintenance Hub & Records (Create, Update, Sign-off)',
                    'Preventive Maintenance Scheduling (Interval Tracking)',
                    'Physical Asset Inspections & Diagnostic Reports',
                    'Reported Incident Assets (Filing & Updating)',
                    'Asset History & Audit Trail Review',
                    'Asset Locations Inquiry',
                ],
            ],
            // Read-only viewer role restricted from write endpoints across controllers.
            [
                'key'         => 'viewer',
                'name'        => 'Staff for Viewing',
                'badge'       => 'secondary',
                'description' => 'Read-only inquiry access to asset registries, location mappings, and incident monitoring logs.',
                'scope'       => 'Read-Only Catalog',
                'permissions' => [
                    'Read-only Asset Catalog & Specifications Inquiry',
                    'Asset Locations Inquiry',
                    'Incident Monitoring View',
                    'Personal Profile Settings',
                ],
            ],
        ];
    @endphp

    {{-- Roles Table --}}
    {{-- Card wrapper (x-card) displaying each system role alongside live user counts --}}
    <x-card>
        {{-- Horizontal scroll container for narrow viewports --}}
        <div class="overflow-x-auto">
            {{-- RBAC overview table listing roles, scopes, user counts, and modal triggers --}}
            <table class="w-full text-left border-collapse">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-6 py-3.5 text-left text-xs font-bold text-gray-700 uppercase tracking-wider">Role Name</th>
                        <th class="px-6 py-3.5 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">Functional Scope</th>
                        <th class="px-6 py-3.5 text-left text-xs font-bold text-gray-700 uppercase tracking-wider">Description</th>
                        <th class="px-6 py-3.5 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">Assigned Users</th>
                        <th class="px-6 py-3.5 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">Enforcement</th>
                        <th class="px-6 py-3.5 text-right text-xs font-bold text-gray-700 uppercase tracking-wider">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    {{-- Iterate through each configured role in $rolesData --}}
                    @foreach($rolesData as $role)
                        {{-- Query active user count per role; inventory_officer aggregates legacy role aliases --}}
                        @php
                            // Count active (non-soft-deleted) User records assigned to this role bucket.
                            $userCount = $role['key'] === 'inventory_officer'
                                ? \App\Models\User::whereIn('role', ['inventory_officer', 'maintenance_officer', 'bdrrmc_officer'])->count()
                                : \App\Models\User::where('role', $role['key'])->count();
                        @endphp
                        <tr class="hover:bg-gray-50 transition-colors">
                            {{-- Role indicator dot and display name --}}
                            <td class="px-6 py-4 align-middle whitespace-nowrap text-left">
                                <div class="flex items-center gap-2.5">
                                    <div class="w-2.5 h-2.5 rounded-full {{ $role['badge'] === 'danger' ? 'bg-red-500' : ($role['badge'] === 'primary' ? 'bg-blue-600' : ($role['badge'] === 'warning' ? 'bg-amber-500' : ($role['badge'] === 'success' ? 'bg-emerald-500' : 'bg-gray-400'))) }}"></div>
                                    <p class="text-sm font-bold text-gray-900">{{ $role['name'] }}</p>
                                </div>
                            </td>
                            {{-- Functional scope badge rendered via x-badge component --}}
                            <td class="px-6 py-4 align-middle whitespace-nowrap text-center">
                                <x-badge variant="{{ $role['badge'] }}" size="sm">{{ $role['scope'] }}</x-badge>
                            </td>
                            {{-- Concise summary of role responsibilities --}}
                            <td class="px-6 py-4 align-middle text-xs text-gray-600 max-w-xs text-left">{{ $role['description'] }}</td>
                            {{-- Live count of assigned user accounts --}}
                            <td class="px-6 py-4 align-middle whitespace-nowrap text-center">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-800">
                                    <i class="fas fa-users text-gray-500 text-[10px]"></i>
                                    {{ $userCount }} {{ Str::plural('account', $userCount) }}
                                </span>
                            </td>
                            {{-- Static policy enforcement indicator --}}
                            <td class="px-6 py-4 align-middle whitespace-nowrap text-center">
                                <span class="inline-flex items-center gap-1 text-xs text-emerald-700 font-medium">
                                    <i class="fas fa-check-circle text-emerald-500"></i> Active Policy
                                </span>
                            </td>
                            {{-- Button opening #view-role-modal populated with this role's permissions --}}
                            <td class="px-6 py-4 align-middle whitespace-nowrap text-right text-sm">
                                <button
                                    type="button"
                                    onclick="viewRoleDetails(@js($role['name']), @js($role['scope']), @js($role['description']), @js($role['permissions']), {{ $userCount }})"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 transition-colors text-xs font-semibold"
                                >
                                    <i class="fas fa-list-check text-blue-600"></i>
                                    <span>Permissions</span>
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-card>

    {{-- View Role Permissions Modal --}}
    {{-- Modal component (x-modal) displaying full permission checklist for the selected role --}}
    <x-modal id="view-role-modal" title="Role Permissions & Authority Matrix">
        <div class="space-y-4">
            {{-- Role summary header card populated dynamically by viewRoleDetails() --}}
            <div class="p-4 bg-gray-50 border border-gray-200 rounded-xl">
                <div class="flex items-center justify-between mb-1">
                    <h3 id="role_modal_title" class="text-base font-bold text-gray-900">Role Title</h3>
                    <span id="role_modal_scope" class="px-2.5 py-0.5 text-xs font-semibold rounded-full bg-blue-100 text-blue-800">Scope</span>
                </div>
                <p id="role_modal_desc" class="text-xs text-gray-600 mt-1"></p>
                <div class="mt-2 text-xs text-gray-500">
                    Active assigned accounts: <strong id="role_modal_users" class="text-gray-800">0</strong>
                </div>
            </div>

            {{-- Dynamic list container populated with checkmark items per granted capability --}}
            <div>
                <h4 class="text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">Granted Authorities & Capabilities:</h4>
                <ul id="role_modal_perms" class="space-y-2 text-xs text-gray-700"></ul>
            </div>

            {{-- Modal footer close action using global window.closeModal() helper --}}
            <div class="pt-4 border-t border-gray-200">
                <x-button variant="secondary" type="button" onclick="window.closeModal('view-role-modal')" class="w-full">
                    Close Details
                </x-button>
            </div>
        </div>
    </x-modal>

    {{-- Push role modal hydration script into the layout's scripts stack --}}
    @push('scripts')
        <script>
            // Populate the Role Permissions modal fields and open it via the global modal helper.
            function viewRoleDetails(name, scope, desc, perms, userCount) {
                // Set role title, functional scope pill, description, and formatted account count.
                document.getElementById('role_modal_title').textContent = name;
                document.getElementById('role_modal_scope').textContent = scope;
                document.getElementById('role_modal_desc').textContent = desc;
                document.getElementById('role_modal_users').textContent = userCount + ' user account' + (userCount === 1 ? '' : 's');

                // Rebuild the permission checklist items inside #role_modal_perms.
                const listEl = document.getElementById('role_modal_perms');
                listEl.innerHTML = '';
                perms.forEach(perm => {
                    const li = document.createElement('li');
                    li.className = 'flex items-start gap-2 p-2 rounded-lg bg-gray-50 border border-gray-100';
                    li.innerHTML = `<i class="fas fa-check text-emerald-600 mt-0.5 text-xs flex-shrink-0"></i> <span>${perm}</span>`;
                    listEl.appendChild(li);
                });

                // Open the #view-role-modal dialog using the shared admin layout modal controller.
                window.openModal('view-role-modal');
            }
        </script>
    @endpush
@endsection
