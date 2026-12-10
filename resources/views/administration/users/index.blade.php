{{-- Inherit the shared admin layout shell (resources/views/layouts/admin.blade.php) --}}
@extends('layouts.admin')

{{-- Set the page title for User Management --}}
@section('title', 'Users - BDES')

{{-- Map internal database role slugs to human-readable labels used in filters, badges, and modals --}}
@php
    // Display label lookup shared across filter dropdowns, row details, and Add/Edit User forms.
    $roleLabels = [
        'administrator'     => 'Admin',
        'inventory_officer' => 'Inventory & Maintenance',
        'viewer'            => 'Staff (Viewing)',
    ];
@endphp

{{-- Main content section rendered by UserController@index --}}
@section('content')
    {{-- Page Header --}}
    {{-- Displays title, breadcrumbs, and the Add User modal trigger button --}}
    <x-page-header 
        title="User Management"
        icon="fas fa-users-gear"
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'User Management'],
            ['label' => 'Users']
        ]"
    >
        {{-- Header action button opening the Add New User modal --}}
        <x-slot:actions>
            <button onclick="openAddUserModal()" class="inline-flex items-center gap-2 px-5 py-2.5 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors font-medium text-sm shadow-sm">
                <i class="fas fa-plus"></i>
                Add User
            </button>
        </x-slot:actions>
    </x-page-header>

    {{-- Filters --}}
    {{-- Filter bar submitting GET queries to UserController@index (users.index) --}}
    <x-card class="mb-6 overflow-visible">
    <div class="flex flex-col sm:flex-row gap-4">
        {{-- Keyword search bar filtering name, username, phone, or email --}}
        <div class="flex-1">
            <form action="{{ route('users.index') }}" method="GET">
                <x-search-bar name="search" value="{{ request('search') }}" placeholder="Search users by name, username or phone number..." />
            </form>
        </div>
        {{-- Role filter dropdown auto-submitting on change --}}
        <form action="{{ route('users.index') }}" method="GET">
            <select name="role" onchange="this.form.submit()" class="flex items-center gap-2 pl-4 pr-10 py-2 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="">All Roles</option>
                @foreach($roleLabels as $value => $label)
                    <option value="{{ $value }}" {{ request('role') === $value ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </form>
        {{-- Account status filter (active, soft-deleted/archived, or inactive) --}}
        <form action="{{ route('users.index') }}" method="GET">
            <select name="status" onchange="this.form.submit()" class="flex items-center gap-2 pl-4 pr-10 py-2 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="">All Statuses</option>
                <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Active</option>
                <option value="archived" {{ request('status') === 'archived' ? 'selected' : '' }}>Archived (Deleted)</option>
                <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>Inactive</option>
            </select>
        </form>
    </div>
    </x-card>

    {{-- Users Table --}}
    {{-- Paginated table of User records passed from UserController@index --}}
    <x-card :padding="false">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-6 py-3.5 text-left text-xs font-bold text-gray-700 uppercase tracking-wider">Name</th>
                        <th class="px-6 py-3.5 text-left text-xs font-bold text-gray-700 uppercase tracking-wider">Phone Number / Username</th>
                        <th class="px-6 py-3.5 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">Role</th>
                        <th class="px-6 py-3.5 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">Status</th>
                        <th class="px-6 py-3.5 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">Password Status</th>
                        <th class="px-6 py-3.5 text-right text-xs font-bold text-gray-700 uppercase tracking-wider">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    {{-- Loop through paginated $users; fall back to empty-state row when empty --}}
                    @forelse($users as $user)
                        {{-- Format phone number in local 09... notation and assemble JSON payload for row-click modal --}}
                        @php
                            // Convert +63 prefix into local 09... format for display consistency.
                            $displayPhone = $user->phone_number
                                ? preg_replace('/^\+?63/', '0', $user->phone_number)
                                : null;
                            // Build serialized user summary passed to openUserDetailsModal().
                            $userDetail = [
                                'name'            => $user->name,
                                'username'        => $user->username,
                                'phone_number'    => $displayPhone ?: 'Not provided',
                                'role'            => $roleLabels[$user->role] ?? ucwords(str_replace('_', ' ', $user->role)),
                                'status'          => $user->trashed() ? 'Archived (Deleted)' : ($user->is_active ? 'Active' : 'Inactive'),
                                'password_status' => $user->must_change_password ? 'Not Yet Changed' : 'Changed',
                                'created_at'      => $user->created_at?->format('M d, Y h:i A') ?? 'N/A',
                            ];
                        @endphp
                        {{-- Clicking anywhere on the row (outside buttons/forms) opens the read-only User Account Details modal --}}
                        <tr class="hover:bg-blue-50/40 cursor-pointer transition-colors"
                            onclick='if(!event.target.closest("button, a, form, input, select")) openUserDetailsModal(@json($userDetail));'
                            title="Click to view user account details">
                            {{-- Avatar initial + full user name --}}
                            <td class="px-6 py-4 align-middle whitespace-nowrap text-left">
                                <div class="flex items-center gap-3">
                                    <div class="flex-shrink-0">
                                        <div class="flex items-center justify-center h-8 w-8 rounded-full bg-blue-100 text-blue-600 text-sm font-semibold">
                                            {{ substr($user->name, 0, 1) }}
                                        </div>
                                    </div>
                                    <p class="text-sm font-medium text-gray-900">{{ $user->name }}</p>
                                </div>
                            </td>
                            {{-- Phone number, optional distinct username, and OTP verification badge --}}
                            <td class="px-6 py-4 align-middle whitespace-nowrap text-sm text-gray-600 text-left">
                                @if($displayPhone)
                                    <div class="flex items-center gap-2">
                                        <span class="font-medium text-gray-800">
                                            {{ $displayPhone }}@if($user->username && $user->username !== $displayPhone) <span class="text-gray-400 font-normal">/ {{ $user->username }}</span>@endif
                                        </span>
                                        @if($user->phone_verified_at)
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium bg-emerald-50 text-emerald-700 border border-emerald-200" title="Verified at {{ $user->phone_verified_at->format('M d, Y h:i A') }}">
                                                <i class="fas fa-circle-check text-[10px]"></i> Verified
                                            </span>
                                        @else
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium bg-amber-50 text-amber-700 border border-amber-200">
                                                <i class="fas fa-clock text-[10px]"></i> Unverified
                                            </span>
                                        @endif
                                    </div>
                                @else
                                    <span class="text-xs text-gray-500">Not set <span class="text-gray-400">/ {{ $user->username }}</span></span>
                                @endif
                            </td>
                            {{-- Role badge computed via User::getRoleLabelAttribute() --}}
                            <td class="px-6 py-4 align-middle whitespace-nowrap text-center">
                                <x-badge variant="primary" size="sm">{{ $user->role_label }}</x-badge>
                            </td>
                            {{-- Account status badge (Archived if soft-deleted, otherwise Active/Inactive) --}}
                            <td class="px-6 py-4 align-middle whitespace-nowrap text-center">
                                @if($user->trashed())
                                    <x-badge variant="danger" size="sm">Archived</x-badge>
                                @else
                                    <x-badge :variant="$user->is_active ? 'success' : 'secondary'" size="sm">
                                        {{ $user->is_active ? 'Active' : 'Inactive' }}
                                    </x-badge>
                                @endif
                            </td>
                            {{-- Indicates whether user still uses the temporary initial/reset password --}}
                            <td class="px-6 py-4 align-middle whitespace-nowrap text-center">
                                @if($user->must_change_password)
                                    <x-badge variant="warning" size="sm">Not Yet Changed</x-badge>
                                @else
                                    <x-badge variant="success" size="sm">Changed</x-badge>
                                @endif
                            </td>
                            {{-- Action controls: Restore for archived accounts; Edit, Toggle Active, Reset Password, Archive for live accounts --}}
                            <td class="px-6 py-4 align-middle whitespace-nowrap text-sm text-right">
                                <div class="flex items-center justify-end gap-2">
                                    @if($user->trashed())
                                        {{-- Restore soft-deleted user via UserController@restore (`users.restore`) --}}
                                        <form action="{{ route('users.restore', $user->id) }}" method="POST" class="inline-block" onsubmit="return confirmSecureAction(event, this, { title: 'Restore User Account', itemName: '{{ addslashes($user->name) }} ({{ $user->username }})', warning: 'This account will be reactivated and restored to active user listings.', confirmText: 'Yes, Restore Account', iconClass: 'fas fa-trash-arrow-up', isDestructive: false });">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="p-2 rounded hover:bg-emerald-50 transition-colors text-emerald-600 hover:text-emerald-800" title="Restore Account">
                                                <i class="fas fa-trash-arrow-up"></i>
                                            </button>
                                        </form>
                                    @else
                                        {{-- Open Edit User modal pre-filled with the user's current attributes --}}
                                        <button
                                            onclick="openEditUserModal({{ $user->id }}, @js($user->first_name), @js($user->middle_name), @js($user->last_name), @js($user->suffix), @js($user->username), @js($user->phone_number), @js($user->role))"
                                            class="p-2 rounded hover:bg-gray-100 transition-colors text-yellow-600 hover:text-yellow-800" title="Edit"
                                        >
                                            <i class="fas fa-edit"></i>
                                        </button>

                                        {{-- Hide enable/disable toggle for the currently logged-in administrator --}}
                                        @if(auth()->id() !== $user->id)
                                            {{-- Toggle active status via UserController@toggleActive (`users.toggle-active`) --}}
                                            <form action="{{ route('users.toggle-active', $user) }}" method="POST" class="inline-block" onsubmit="return confirmSecureAction(event, this, { title: '{{ $user->is_active ? 'Disable' : 'Enable' }} User Account', itemName: '{{ addslashes($user->name) }} ({{ $user->username }})', warning: '{{ $user->is_active ? 'This user will be temporarily blocked from signing in.' : 'This user account will regain active sign-in access.' }}', confirmText: '{{ $user->is_active ? 'Yes, Disable Account' : 'Yes, Enable Account' }}', iconClass: 'fas {{ $user->is_active ? 'fa-user-slash' : 'fa-user-check' }}', isDestructive: {{ $user->is_active ? 'true' : 'false' }} });">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="p-2 rounded hover:bg-gray-100 transition-colors {{ $user->is_active ? 'text-orange-600 hover:text-orange-800' : 'text-green-600 hover:text-green-800' }}" title="{{ $user->is_active ? 'Disable account' : 'Enable account' }}">
                                                    <i class="fas {{ $user->is_active ? 'fa-user-slash' : 'fa-user-check' }}"></i>
                                                </button>
                                            </form>
                                        @endif

                                        {{-- Reset password to DEFAULT_TEMP_PASSWORD via UserController@resetPassword (`users.reset-password`) --}}
                                        <form action="{{ route('users.reset-password', $user) }}" method="POST" class="inline-block" onsubmit="return confirmSecureAction(event, this, { title: 'Reset User Password', itemName: '{{ addslashes($user->name) }} ({{ $user->username }})', warning: 'The account password will be reset to temporary default ({{ \App\Models\User::DEFAULT_TEMP_PASSWORD }}).', confirmText: 'Yes, Reset Password', iconClass: 'fas fa-key', isDestructive: false });">
                                            @csrf
                                            <button type="submit" class="p-2 rounded hover:bg-gray-100 transition-colors text-blue-600 hover:text-blue-800" title="Reset to {{ \App\Models\User::DEFAULT_TEMP_PASSWORD }}">
                                                <i class="fas fa-key"></i>
                                            </button>
                                        </form>

                                        {{-- Hide archive/delete button for the currently logged-in administrator --}}
                                        @if(auth()->id() !== $user->id)
                                            {{-- Soft-delete (archive) account via UserController@destroy (`users.destroy`) --}}
                                            <form action="{{ route('users.destroy', $user) }}" method="POST" class="inline-block" onsubmit="return confirmSecureDelete(event, this, 'User Account: {{ addslashes($user->name) }} ({{ $user->username }})', 'This user account will be archived and will lose system access.');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="p-2 rounded hover:bg-gray-100 transition-colors text-red-600 hover:text-red-800" title="Archive / Delete">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        @endif
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        {{-- Empty-state fallback with quick Add User call to action --}}
                        <tr>
                            <td colspan="6" class="px-6 py-8">
                                <x-empty-state
                                    icon="fas fa-users"
                                    title="No users found"
                                    message="Start by adding your first user to the system"
                                >
                                    <button onclick="openAddUserModal()" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors font-medium">
                                        <i class="fas fa-plus"></i>
                                        Add User
                                    </button>
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination controls preserving active filters --}}
        <div class="px-6 py-4">
            {{ $users->links() }}
        </div>
    </x-card>

    {{-- Add User Modal --}}
    {{-- Re-opens automatically on validation error if the failed submission came from add_user --}}
    <x-modal id="add-user-modal" title="Add New User" :show="$errors->any() && old('_form') === 'add_user'">
        {{-- Submits new user payload to UserController@store (`users.store`) --}}
        <form class="space-y-4" action="{{ route('users.store') }}" method="POST">
            @csrf
            {{-- Hidden marker identifying which modal submitted for validation re-open and store() behavior --}}
            <input type="hidden" name="_form" value="add_user">

            {{-- First and middle name inputs with live full-name duplicate feedback --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-form-group label="First Name" required>
                    <input type="text" name="first_name" id="add-user-first-name" placeholder="e.g., Juan" value="{{ old('first_name') }}" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                    <span id="add-user-name-error" class="hidden text-[11px] text-rose-600 font-medium mt-1"></span>
                </x-form-group>

                <x-form-group label="Middle Name (Optional)">
                    <input type="text" name="middle_name" id="add-user-middle-name" placeholder="e.g., Santos" value="{{ old('middle_name') }}" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                </x-form-group>
            </div>

            {{-- Last name and optional suffix selector --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-form-group label="Last Name" required>
                    <input type="text" name="last_name" id="add-user-last-name" placeholder="e.g., Dela Cruz" value="{{ old('last_name') }}" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                </x-form-group>

                <x-form-group label="Suffix (Optional)">
                    <select name="suffix" id="add-user-suffix" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                        <option value="">None</option>
                        @foreach(['Jr.', 'Sr.', 'II', 'III', 'IV', 'V'] as $sfx)
                            <option value="{{ $sfx }}" {{ old('suffix') === $sfx ? 'selected' : '' }}>{{ $sfx }}</option>
                        @endforeach
                    </select>
                </x-form-group>
            </div>

            {{-- Username (auto-synced from phone unless manually edited) and Philippine mobile number --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-form-group label="Username" required>
                    <div class="relative">
                        <input type="text" name="username" id="add-user-username" placeholder="09171234567" value="{{ old('username') }}" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                    </div>
                    <span id="add-user-username-hint" class="text-[11px] text-gray-500 mt-1 block">Auto-filled from Phone Number.</span>
                </x-form-group>

                <x-form-group label="Phone Number" required>
                    <div class="relative">
                        <input
                            type="tel"
                            name="phone_number"
                            id="add-user-phone"
                            placeholder="09171234567"
                            value="{{ old('phone_number', '+63') }}"
                            required
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                        >
                    </div>
                    <span id="add-user-phone-error" class="hidden text-[11px] text-rose-600 font-medium mt-1"></span>
                    <span class="text-[11px] text-gray-500 mt-1 block">Supports +639XXXXXXXXX or 09XXXXXXXXX format.</span>
                </x-form-group>
            </div>

            {{-- System role selector populated from $roleLabels --}}
            <x-form-group label="Role" required>
                <select name="role" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                    <option value="">Select Role</option>
                    @foreach($roleLabels as $value => $label)
                        <option value="{{ $value }}" {{ old('role') === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </x-form-group>

            {{-- Auto-set password & OTP info --}}
            <div class="p-3 bg-blue-50 border border-blue-200 rounded-lg text-xs text-blue-800 flex items-start gap-2.5">
                <i class="fas fa-shield-halved text-blue-600 text-sm mt-0.5"></i>
                <div>
                    <p>Temporary password will be automatically set to: <strong>{{ \App\Models\User::DEFAULT_TEMP_PASSWORD }}</strong></p>
                    <p class="mt-0.5 text-blue-700">A 6-digit SMS OTP will be sent to the user's phone number for first-time verification.</p>
                </div>
            </div>

            {{-- Modal footer submit and cancel actions --}}
            <div class="flex gap-3 mt-6">
                <x-button variant="primary" type="submit" id="add-user-submit-btn" class="flex-1">Create User</x-button>
                <x-button variant="secondary" type="button" onclick="window.closeModal('add-user-modal')" class="flex-1">Cancel</x-button>
            </div>
        </form>
    </x-modal>

    {{-- Edit User Modal --}}
    {{-- Action URL `/users/{id}` is assigned dynamically by openEditUserModal() --}}
    <x-modal id="edit-user-modal" title="Edit User" :show="$errors->any() && old('_form') === 'edit_user'">
        {{-- Submits PUT request to UserController@update (`users.update`) --}}
        <form class="space-y-4" id="edit-user-form" method="POST">
            @csrf
            @method('PUT')
            {{-- Hidden marker identifying edit_user validation errors --}}
            <input type="hidden" name="_form" value="edit_user">

            {{-- First and middle name fields --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-form-group label="First Name" required>
                    <input type="text" name="first_name" id="edit-user-first-name" value="{{ old('_form') === 'edit_user' ? old('first_name') : '' }}" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                </x-form-group>

                <x-form-group label="Middle Name (Optional)">
                    <input type="text" name="middle_name" id="edit-user-middle-name" value="{{ old('_form') === 'edit_user' ? old('middle_name') : '' }}" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                </x-form-group>
            </div>

            {{-- Last name and optional suffix fields --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-form-group label="Last Name" required>
                    <input type="text" name="last_name" id="edit-user-last-name" value="{{ old('_form') === 'edit_user' ? old('last_name') : '' }}" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                </x-form-group>

                <x-form-group label="Suffix (Optional)">
                    <select name="suffix" id="edit-user-suffix" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                        <option value="">None</option>
                        @foreach(['Jr.', 'Sr.', 'II', 'III', 'IV', 'V'] as $sfx)
                            <option value="{{ $sfx }}">{{ $sfx }}</option>
                        @endforeach
                    </select>
                </x-form-group>
            </div>

            {{-- Username and phone number fields --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-form-group label="Username" required>
                    <input type="text" name="username" id="edit-user-username" value="{{ old('_form') === 'edit_user' ? old('username') : '' }}" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                </x-form-group>

                <x-form-group label="Phone Number">
                    <input type="tel" name="phone_number" id="edit-user-phone" placeholder="+639171234567" value="{{ old('_form') === 'edit_user' ? old('phone_number') : '' }}" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                </x-form-group>
            </div>

            {{-- Role selector --}}
            <x-form-group label="Role" required>
                <select name="role" id="edit-user-role" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                    @foreach($roleLabels as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </x-form-group>

            {{-- Modal footer save and cancel buttons --}}
            <div class="flex gap-3 mt-6">
                <x-button variant="primary" type="submit" class="flex-1">Save Changes</x-button>
                <x-button variant="secondary" type="button" onclick="window.closeModal('edit-user-modal')" class="flex-1">Cancel</x-button>
            </div>
        </form>
    </x-modal>

    {{-- Push interactive client-side validation, modal hydration, and the User Account Details modal --}}
    @push('scripts')
        <script>
            // Existing usernames, names, and phone numbers for instant uniqueness checks
            const existingUsernames = new Set(@json(\App\Models\User::withTrashed()->pluck('username')->filter()->map(fn($u) => strtolower($u))));
            const existingNames = new Set(@json($existingNames ?? []));
            const existingPhones = new Set(@json($existingPhones ?? []));

            // Cache DOM references for the Add User modal inputs, hints, error banners, and submit button.
            const addFirstNameInput = document.getElementById('add-user-first-name');
            const addMiddleNameInput = document.getElementById('add-user-middle-name');
            const addLastNameInput = document.getElementById('add-user-last-name');
            const addSuffixInput = document.getElementById('add-user-suffix');
            const addPhoneInput = document.getElementById('add-user-phone');
            const addUsernameInput = document.getElementById('add-user-username');
            const addUsernameHint = document.getElementById('add-user-username-hint');
            const addNameError = document.getElementById('add-user-name-error');
            const addPhoneError = document.getElementById('add-user-phone-error');
            const addSubmitBtn = document.getElementById('add-user-submit-btn');

            // Track whether the admin manually typed a custom username instead of using the phone auto-fill.
            let usernameManuallyChanged = {{ old('username') ? 'true' : 'false' }};

            // Normalize Philippine mobile inputs (+639... or 639...) to local 09... format for matching.
            function normalizePhoneLocal(val) {
                const digits = (val || '').replace(/[^0-9+]/g, '');
                if (digits.startsWith('+63')) return '0' + digits.slice(3);
                if (digits.startsWith('63') && digits.length >= 12) return '0' + digits.slice(2);
                return digits;
            }

            // Check full name and phone number against preloaded Sets and disable submit on conflicts.
            function validateAddUserUniqueness() {
                // Assemble normalized full name from the four name fields.
                const parts = [
                    (addFirstNameInput?.value || '').trim(),
                    (addMiddleNameInput?.value || '').trim(),
                    (addLastNameInput?.value || '').trim(),
                    (addSuffixInput?.value || '').trim(),
                ].filter(Boolean);
                const fullName = parts.join(' ').replace(/\s+/g, ' ').toLowerCase();
                const hasDuplicateName = fullName.length > 0 && existingNames.has(fullName);

                // Toggle the inline full-name duplicate error message.
                if (addNameError) {
                    if (hasDuplicateName) {
                        addNameError.textContent = 'This full name is already registered. Names must be unique.';
                        addNameError.classList.remove('hidden');
                    } else {
                        addNameError.textContent = '';
                        addNameError.classList.add('hidden');
                    }
                }

                // Compare normalized 09... mobile number against existing user phones.
                const localPhone = normalizePhoneLocal(addPhoneInput?.value || '');
                const hasDuplicatePhone = localPhone.length >= 10 && existingPhones.has(localPhone);

                // Toggle the inline duplicate phone error message.
                if (addPhoneError) {
                    if (hasDuplicatePhone) {
                        addPhoneError.textContent = 'This phone number is already registered.';
                        addPhoneError.classList.remove('hidden');
                    } else {
                        addPhoneError.textContent = '';
                        addPhoneError.classList.add('hidden');
                    }
                }

                // Disable the submit button whenever either name or phone collides.
                if (addSubmitBtn) {
                    const blocked = hasDuplicateName || hasDuplicatePhone;
                    addSubmitBtn.disabled = blocked;
                    addSubmitBtn.classList.toggle('opacity-50', blocked);
                    addSubmitBtn.classList.toggle('cursor-not-allowed', blocked);
                }
            }

            // Reset auto-username tracking when opening cleanly and open #add-user-modal.
            function openAddUserModal() {
                if (!{!! json_encode(old('_form') === 'add_user') !!}) {
                    usernameManuallyChanged = false;
                }
                validateAddUserUniqueness();
                window.openModal('add-user-modal');
            }

            // Reset the manual username flag whenever the Add User modal closes.
            window.addEventListener('modal:closed', function(e) {
                if (e.detail === 'add-user-modal') {
                    usernameManuallyChanged = false;
                }
            });

            // Switch between manual custom username mode and phone auto-fill mode on input.
            addUsernameInput?.addEventListener('input', function() {
                usernameManuallyChanged = this.value.trim().length > 0;
                if (!usernameManuallyChanged) {
                    autoGenerateCredentials();
                } else if (addUsernameHint) {
                    addUsernameHint.innerHTML = '<span class="text-gray-500 text-[11px]"><i class="fas fa-pen text-gray-400 mr-1"></i> Custom username entered.</span>';
                }
            });

            // Sync the username input to the normalized 09... phone number unless manually overridden.
            function autoGenerateCredentials() {
                const localPhone = normalizePhoneLocal(addPhoneInput?.value || '');
                if (!usernameManuallyChanged && addUsernameInput) {
                    if (localPhone && localPhone !== '+') {
                        addUsernameInput.value = localPhone;
                        if (addUsernameHint) {
                            addUsernameHint.innerHTML = '<span class="text-emerald-600 font-medium text-[11px]"><i class="fas fa-phone mr-1"></i> Using phone number as username.</span>';
                        }
                    } else {
                        addUsernameInput.value = '';
                        if (addUsernameHint) {
                            addUsernameHint.innerHTML = '<span class="text-[11px] text-gray-500">Auto-filled from Phone Number.</span>';
                        }
                    }
                }
                validateAddUserUniqueness();
            }

            // Bind live duplicate checking and credential auto-fill to Add User form inputs.
            addFirstNameInput?.addEventListener('input', validateAddUserUniqueness);
            addMiddleNameInput?.addEventListener('input', validateAddUserUniqueness);
            addLastNameInput?.addEventListener('input', validateAddUserUniqueness);
            addSuffixInput?.addEventListener('change', validateAddUserUniqueness);
            addPhoneInput?.addEventListener('input', autoGenerateCredentials);

            // Populate the Edit User modal form fields and point its action URL to /users/{id}.
            function openEditUserModal(id, firstName, middleName, lastName, suffix, username, phoneNumber, role) {
                const form = document.getElementById('edit-user-form');
                form.action = `/users/${id}`;
                document.getElementById('edit-user-first-name').value = firstName || '';
                document.getElementById('edit-user-middle-name').value = middleName || '';
                document.getElementById('edit-user-last-name').value = lastName || '';
                document.getElementById('edit-user-suffix').value = suffix || '';
                document.getElementById('edit-user-username').value = username || '';
                document.getElementById('edit-user-phone').value = phoneNumber ? phoneNumber.replace(/^\+?63/, '0') : '';
                document.getElementById('edit-user-role').value = role || '';
                window.openModal('edit-user-modal');
            }

            // Auto-clear +63 prefix on backspace/delete so user can immediately type 09...
            ['add-user-phone', 'edit-user-phone'].forEach(function (id) {
                const phoneInput = document.getElementById(id);
                if (!phoneInput) return;

                // Clear partial country code prefix cleanly on Backspace or Delete keydown.
                phoneInput.addEventListener('keydown', function (e) {
                    if (e.key === 'Backspace' || e.key === 'Delete') {
                        const val = phoneInput.value.trim();
                        if (val === '+63' || val === '+6' || val === '+' || val === '63') {
                            e.preventDefault();
                            phoneInput.value = '';
                        }
                    }
                });

                // Also clear leftover prefix fragments after mobile/IME delete input events.
                phoneInput.addEventListener('input', function (e) {
                    if (e.inputType && e.inputType.startsWith('delete')) {
                        const val = phoneInput.value.trim();
                        if (val === '+6' || val === '+' || val === '63') {
                            phoneInput.value = '';
                        }
                    }
                });
            });

            // Populate and display the read-only User Account Details modal when a table row is clicked.
            function openUserDetailsModal(u) {
                document.getElementById('user_detail_name').textContent = u.name || '';
                document.getElementById('user_detail_username').textContent = '@' + (u.username || '');
                document.getElementById('user_detail_role').textContent = u.role || '';
                document.getElementById('user_detail_status').textContent = u.status || '';
                document.getElementById('user_detail_phone').textContent = u.phone_number || 'Not provided';
                document.getElementById('user_detail_password_status').textContent = u.password_status || 'N/A';
                document.getElementById('user_detail_created').textContent = u.created_at || 'N/A';
                window.openModal('user-details-modal');
            }
        </script>

        {{-- Read-only User Account Details modal populated by openUserDetailsModal() --}}
        <x-modal id="user-details-modal" title="User Account Details">
            <div class="space-y-4 text-sm">
                {{-- Header card with full name, @username, and status pill --}}
                <div class="bg-gray-50 rounded-xl p-4 border border-gray-200 flex items-center justify-between gap-4">
                    <div>
                        <h4 id="user_detail_name" class="text-base font-bold text-gray-900"></h4>
                        <p id="user_detail_username" class="text-xs font-mono text-gray-600 mt-0.5"></p>
                    </div>
                    <span id="user_detail_status" class="px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-100 text-blue-800"></span>
                </div>
                {{-- Role and phone number grid --}}
                <div class="grid grid-cols-2 gap-3">
                    <div class="p-3 bg-white rounded-lg border border-gray-200">
                        <p class="text-xs font-semibold uppercase text-gray-500">System Role</p>
                        <p id="user_detail_role" class="font-medium text-gray-900 mt-0.5"></p>
                    </div>
                    <div class="p-3 bg-white rounded-lg border border-gray-200">
                        <p class="text-xs font-semibold uppercase text-gray-500">Phone Number</p>
                        <p id="user_detail_phone" class="font-medium text-gray-900 mt-0.5"></p>
                    </div>
                </div>
                {{-- Password change state and creation timestamp grid --}}
                <div class="grid grid-cols-2 gap-3">
                    <div class="p-3 bg-white rounded-lg border border-gray-200">
                        <p class="text-xs font-semibold uppercase text-gray-500">Password Status</p>
                        <p id="user_detail_password_status" class="font-medium text-gray-900 mt-0.5"></p>
                    </div>
                    <div class="p-3 bg-white rounded-lg border border-gray-200">
                        <p class="text-xs font-semibold uppercase text-gray-500">Account Created</p>
                        <p id="user_detail_created" class="font-medium text-gray-900 mt-0.5"></p>
                    </div>
                </div>
                {{-- Footer close button --}}
                <div class="flex justify-end pt-2 border-t border-gray-200">
                    <button type="button" onclick="closeModal('user-details-modal')" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg text-sm font-medium">Close</button>
                </div>
            </div>
        </x-modal>
    @endpush
@endsection
