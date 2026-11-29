@extends('layouts.admin')

@section('title', 'Users - BDES')

@php
    $roleLabels = [
        'administrator'     => 'Admin',
        'inventory_officer' => 'Inventory & Maintenance',
        'viewer'            => 'Staff (Viewing)',
    ];
@endphp

@section('content')
    {{-- Page Header --}}
    <x-page-header 
        title="User Management"
        icon="fas fa-users-gear"
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'User Management'],
            ['label' => 'Users']
        ]"
    >
        <x-slot:actions>
            <button onclick="openAddUserModal()" class="inline-flex items-center gap-2 px-5 py-2.5 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors font-medium text-sm shadow-sm">
                <i class="fas fa-plus"></i>
                Add User
            </button>
        </x-slot:actions>
    </x-page-header>

    {{-- Filters --}}
    <x-card class="mb-6 overflow-visible">
    <div class="flex flex-col sm:flex-row gap-4">
        <div class="flex-1">
            <form action="{{ route('users.index') }}" method="GET">
                <x-search-bar name="search" value="{{ request('search') }}" placeholder="Search users by name, username or phone number..." />
            </form>
        </div>
        <form action="{{ route('users.index') }}" method="GET">
            <select name="role" onchange="this.form.submit()" class="flex items-center gap-2 pl-4 pr-10 py-2 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="">All Roles</option>
                @foreach($roleLabels as $value => $label)
                    <option value="{{ $value }}" {{ request('role') === $value ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </form>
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
                    @forelse($users as $user)
                        @php
                            $displayPhone = $user->phone_number
                                ? preg_replace('/^\+?63/', '0', $user->phone_number)
                                : null;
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
                        <tr class="hover:bg-blue-50/40 cursor-pointer transition-colors"
                            onclick='if(!event.target.closest("button, a, form, input, select")) openUserDetailsModal(@json($userDetail));'
                            title="Click to view user account details">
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
                            <td class="px-6 py-4 align-middle whitespace-nowrap text-center">
                                <x-badge variant="primary" size="sm">{{ $user->role_label }}</x-badge>
                            </td>
                            <td class="px-6 py-4 align-middle whitespace-nowrap text-center">
                                @if($user->trashed())
                                    <x-badge variant="danger" size="sm">Archived</x-badge>
                                @else
                                    <x-badge :variant="$user->is_active ? 'success' : 'secondary'" size="sm">
                                        {{ $user->is_active ? 'Active' : 'Inactive' }}
                                    </x-badge>
                                @endif
                            </td>
                            <td class="px-6 py-4 align-middle whitespace-nowrap text-center">
                                @if($user->must_change_password)
                                    <x-badge variant="warning" size="sm">Not Yet Changed</x-badge>
                                @else
                                    <x-badge variant="success" size="sm">Changed</x-badge>
                                @endif
                            </td>
                            <td class="px-6 py-4 align-middle whitespace-nowrap text-sm text-right">
                                <div class="flex items-center justify-end gap-2">
                                    @if($user->trashed())
                                        <form action="{{ route('users.restore', $user->id) }}" method="POST" class="inline-block" onsubmit="return confirmSecureAction(event, this, { title: 'Restore User Account', itemName: '{{ addslashes($user->name) }} ({{ $user->username }})', warning: 'This account will be reactivated and restored to active user listings.', confirmText: 'Yes, Restore Account', iconClass: 'fas fa-trash-arrow-up', isDestructive: false });">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="p-2 rounded hover:bg-emerald-50 transition-colors text-emerald-600 hover:text-emerald-800" title="Restore Account">
                                                <i class="fas fa-trash-arrow-up"></i>
                                            </button>
                                        </form>
                                    @else
                                        <button
                                            onclick="openEditUserModal({{ $user->id }}, @js($user->first_name), @js($user->middle_name), @js($user->last_name), @js($user->suffix), @js($user->username), @js($user->phone_number), @js($user->role))"
                                            class="p-2 rounded hover:bg-gray-100 transition-colors text-yellow-600 hover:text-yellow-800" title="Edit"
                                        >
                                            <i class="fas fa-edit"></i>
                                        </button>

                                        @if(auth()->id() !== $user->id)
                                            <form action="{{ route('users.toggle-active', $user) }}" method="POST" class="inline-block" onsubmit="return confirmSecureAction(event, this, { title: '{{ $user->is_active ? 'Disable' : 'Enable' }} User Account', itemName: '{{ addslashes($user->name) }} ({{ $user->username }})', warning: '{{ $user->is_active ? 'This user will be temporarily blocked from signing in.' : 'This user account will regain active sign-in access.' }}', confirmText: '{{ $user->is_active ? 'Yes, Disable Account' : 'Yes, Enable Account' }}', iconClass: 'fas {{ $user->is_active ? 'fa-user-slash' : 'fa-user-check' }}', isDestructive: {{ $user->is_active ? 'true' : 'false' }} });">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="p-2 rounded hover:bg-gray-100 transition-colors {{ $user->is_active ? 'text-orange-600 hover:text-orange-800' : 'text-green-600 hover:text-green-800' }}" title="{{ $user->is_active ? 'Disable account' : 'Enable account' }}">
                                                    <i class="fas {{ $user->is_active ? 'fa-user-slash' : 'fa-user-check' }}"></i>
                                                </button>
                                            </form>
                                        @endif

                                        <form action="{{ route('users.reset-password', $user) }}" method="POST" class="inline-block" onsubmit="return confirmSecureAction(event, this, { title: 'Reset User Password', itemName: '{{ addslashes($user->name) }} ({{ $user->username }})', warning: 'The account password will be reset to temporary default ({{ \App\Models\User::DEFAULT_TEMP_PASSWORD }}).', confirmText: 'Yes, Reset Password', iconClass: 'fas fa-key', isDestructive: false });">
                                            @csrf
                                            <button type="submit" class="p-2 rounded hover:bg-gray-100 transition-colors text-blue-600 hover:text-blue-800" title="Reset to {{ \App\Models\User::DEFAULT_TEMP_PASSWORD }}">
                                                <i class="fas fa-key"></i>
                                            </button>
                                        </form>

                                        @if(auth()->id() !== $user->id)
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

        <div class="px-6 py-4">
            {{ $users->links() }}
        </div>
    </x-card>

    {{-- Add User Modal --}}
    <x-modal id="add-user-modal" title="Add New User" :show="$errors->any() && old('_form') === 'add_user'">
        <form class="space-y-4" action="{{ route('users.store') }}" method="POST">
            @csrf
            <input type="hidden" name="_form" value="add_user">

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-form-group label="First Name" required>
                    <input type="text" name="first_name" id="add-user-first-name" placeholder="e.g., Juan" value="{{ old('first_name') }}" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                    <span id="add-user-name-error" class="hidden text-[11px] text-rose-600 font-medium mt-1"></span>
                </x-form-group>

                <x-form-group label="Middle Name (Optional)">
                    <input type="text" name="middle_name" id="add-user-middle-name" placeholder="e.g., Santos" value="{{ old('middle_name') }}" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                </x-form-group>
            </div>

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

            <div class="flex gap-3 mt-6">
                <x-button variant="primary" type="submit" id="add-user-submit-btn" class="flex-1">Create User</x-button>
                <x-button variant="secondary" type="button" onclick="window.closeModal('add-user-modal')" class="flex-1">Cancel</x-button>
            </div>
        </form>
    </x-modal>

    {{-- Edit User Modal --}}
    <x-modal id="edit-user-modal" title="Edit User" :show="$errors->any() && old('_form') === 'edit_user'">
        <form class="space-y-4" id="edit-user-form" method="POST">
            @csrf
            @method('PUT')
            <input type="hidden" name="_form" value="edit_user">

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-form-group label="First Name" required>
                    <input type="text" name="first_name" id="edit-user-first-name" value="{{ old('_form') === 'edit_user' ? old('first_name') : '' }}" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                </x-form-group>

                <x-form-group label="Middle Name (Optional)">
                    <input type="text" name="middle_name" id="edit-user-middle-name" value="{{ old('_form') === 'edit_user' ? old('middle_name') : '' }}" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                </x-form-group>
            </div>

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

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-form-group label="Username" required>
                    <input type="text" name="username" id="edit-user-username" value="{{ old('_form') === 'edit_user' ? old('username') : '' }}" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                </x-form-group>

                <x-form-group label="Phone Number">
                    <input type="tel" name="phone_number" id="edit-user-phone" placeholder="+639171234567" value="{{ old('_form') === 'edit_user' ? old('phone_number') : '' }}" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                </x-form-group>
            </div>

            <x-form-group label="Role" required>
                <select name="role" id="edit-user-role" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                    @foreach($roleLabels as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </x-form-group>

            <div class="flex gap-3 mt-6">
                <x-button variant="primary" type="submit" class="flex-1">Save Changes</x-button>
                <x-button variant="secondary" type="button" onclick="window.closeModal('edit-user-modal')" class="flex-1">Cancel</x-button>
            </div>
        </form>
    </x-modal>

    @push('scripts')
        <script>
            // Existing usernames, names, and phone numbers for instant uniqueness checks
            const existingUsernames = new Set(@json(\App\Models\User::withTrashed()->pluck('username')->filter()->map(fn($u) => strtolower($u))));
            const existingNames = new Set(@json($existingNames ?? []));
            const existingPhones = new Set(@json($existingPhones ?? []));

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

            let usernameManuallyChanged = {{ old('username') ? 'true' : 'false' }};

            function normalizePhoneLocal(val) {
                const digits = (val || '').replace(/[^0-9+]/g, '');
                if (digits.startsWith('+63')) return '0' + digits.slice(3);
                if (digits.startsWith('63') && digits.length >= 12) return '0' + digits.slice(2);
                return digits;
            }

            function validateAddUserUniqueness() {
                const parts = [
                    (addFirstNameInput?.value || '').trim(),
                    (addMiddleNameInput?.value || '').trim(),
                    (addLastNameInput?.value || '').trim(),
                    (addSuffixInput?.value || '').trim(),
                ].filter(Boolean);
                const fullName = parts.join(' ').replace(/\s+/g, ' ').toLowerCase();
                const hasDuplicateName = fullName.length > 0 && existingNames.has(fullName);

                if (addNameError) {
                    if (hasDuplicateName) {
                        addNameError.textContent = 'This full name is already registered. Names must be unique.';
                        addNameError.classList.remove('hidden');
                    } else {
                        addNameError.textContent = '';
                        addNameError.classList.add('hidden');
                    }
                }

                const localPhone = normalizePhoneLocal(addPhoneInput?.value || '');
                const hasDuplicatePhone = localPhone.length >= 10 && existingPhones.has(localPhone);

                if (addPhoneError) {
                    if (hasDuplicatePhone) {
                        addPhoneError.textContent = 'This phone number is already registered.';
                        addPhoneError.classList.remove('hidden');
                    } else {
                        addPhoneError.textContent = '';
                        addPhoneError.classList.add('hidden');
                    }
                }

                if (addSubmitBtn) {
                    const blocked = hasDuplicateName || hasDuplicatePhone;
                    addSubmitBtn.disabled = blocked;
                    addSubmitBtn.classList.toggle('opacity-50', blocked);
                    addSubmitBtn.classList.toggle('cursor-not-allowed', blocked);
                }
            }

            function openAddUserModal() {
                if (!{!! json_encode(old('_form') === 'add_user') !!}) {
                    usernameManuallyChanged = false;
                }
                validateAddUserUniqueness();
                window.openModal('add-user-modal');
            }

            window.addEventListener('modal:closed', function(e) {
                if (e.detail === 'add-user-modal') {
                    usernameManuallyChanged = false;
                }
            });

            addUsernameInput?.addEventListener('input', function() {
                usernameManuallyChanged = this.value.trim().length > 0;
                if (!usernameManuallyChanged) {
                    autoGenerateCredentials();
                } else if (addUsernameHint) {
                    addUsernameHint.innerHTML = '<span class="text-gray-500 text-[11px]"><i class="fas fa-pen text-gray-400 mr-1"></i> Custom username entered.</span>';
                }
            });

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

            addFirstNameInput?.addEventListener('input', validateAddUserUniqueness);
            addMiddleNameInput?.addEventListener('input', validateAddUserUniqueness);
            addLastNameInput?.addEventListener('input', validateAddUserUniqueness);
            addSuffixInput?.addEventListener('change', validateAddUserUniqueness);
            addPhoneInput?.addEventListener('input', autoGenerateCredentials);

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

                phoneInput.addEventListener('keydown', function (e) {
                    if (e.key === 'Backspace' || e.key === 'Delete') {
                        const val = phoneInput.value.trim();
                        if (val === '+63' || val === '+6' || val === '+' || val === '63') {
                            e.preventDefault();
                            phoneInput.value = '';
                        }
                    }
                });

                phoneInput.addEventListener('input', function (e) {
                    if (e.inputType && e.inputType.startsWith('delete')) {
                        const val = phoneInput.value.trim();
                        if (val === '+6' || val === '+' || val === '63') {
                            phoneInput.value = '';
                        }
                    }
                });
            });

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

        <x-modal id="user-details-modal" title="User Account Details">
            <div class="space-y-4 text-sm">
                <div class="bg-gray-50 rounded-xl p-4 border border-gray-200 flex items-center justify-between gap-4">
                    <div>
                        <h4 id="user_detail_name" class="text-base font-bold text-gray-900"></h4>
                        <p id="user_detail_username" class="text-xs font-mono text-gray-600 mt-0.5"></p>
                    </div>
                    <span id="user_detail_status" class="px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-100 text-blue-800"></span>
                </div>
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
                <div class="flex justify-end pt-2 border-t border-gray-200">
                    <button type="button" onclick="closeModal('user-details-modal')" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg text-sm font-medium">Close</button>
                </div>
            </div>
        </x-modal>
    @endpush
@endsection
