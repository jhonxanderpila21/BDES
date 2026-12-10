<?php

// Declare the authorization policy namespace under App\Policies.
namespace App\Policies;

// Import the Maintenance work-order model protected by this policy.
use App\Models\Maintenance;
// Import the User model evaluated for active status and role-based permissions.
use App\Models\User;

/**
 * Authorization policy for `App\Models\Maintenance` work orders.
 *
 * Registered in `AppServiceProvider::boot()` via `Gate::policy(Maintenance::class, MaintenancePolicy::class)`
 * and enforced via `Gate::authorize(...)` in `MaintenanceController` (`store`, `update`, `complete`, `destroy`).
 */
class MaintenancePolicy
{
    /**
     * Perform pre-authorization checks.
     */
    public function before(User $user, string $ability): ?bool
    {
        // Block inactive user accounts from all maintenance operations.
        if (!$user->is_active) {
            return false;
        }

        // Administrators and Barangay Captains (`User::isAdmin()`) pass all maintenance checks.
        if ($user->isAdmin()) {
            return true;
        }

        // Fall through to ability-specific methods for other active roles.
        return null;
    }

    /**
     * Determine whether the user can view any maintenance records.
     */
    public function viewAny(User $user): bool
    {
        // All active authenticated users may view the maintenance work-order list.
        return true;
    }

    /**
     * Determine whether the user can view the maintenance record.
     */
    public function view(User $user, Maintenance $maintenance): bool
    {
        // All active authenticated users may inspect individual maintenance records.
        return true;
    }

    /**
     * Determine whether the user can create maintenance work orders.
     */
    public function create(User $user): bool
    {
        // Explicitly deny read-only viewer/staff accounts.
        if ($user->isViewer() || $user->hasRole('viewer', 'staff')) {
            return false;
        }

        // Allow inventory/maintenance/BDRRMC officers (plus admins via `before()`) in `MaintenanceController::store()`.
        return $user->hasRole('inventory_officer', 'maintenance_officer', 'bdrrmc_officer');
    }

    /**
     * Determine whether the user can update the maintenance work order.
     */
    public function update(User $user, Maintenance $maintenance): bool
    {
        // Explicitly deny read-only viewer/staff accounts.
        if ($user->isViewer() || $user->hasRole('viewer', 'staff')) {
            return false;
        }

        // Allow inventory/maintenance/BDRRMC officers (plus admins via `before()`) in `MaintenanceController::update()`.
        return $user->hasRole('inventory_officer', 'maintenance_officer', 'bdrrmc_officer');
    }

    /**
     * Determine whether the user can complete the maintenance work order.
     */
    public function complete(User $user, Maintenance $maintenance): bool
    {
        // Explicitly deny read-only viewer/staff accounts.
        if ($user->isViewer() || $user->hasRole('viewer', 'staff')) {
            return false;
        }

        // Allow inventory/maintenance/BDRRMC officers (plus admins via `before()`) in `MaintenanceController::complete()`.
        return $user->hasRole('inventory_officer', 'maintenance_officer', 'bdrrmc_officer');
    }

    /**
     * Determine whether the user can delete the maintenance record.
     */
    public function delete(User $user, Maintenance $maintenance): bool
    {
        // Explicitly deny read-only viewer/staff accounts.
        if ($user->isViewer() || $user->hasRole('viewer', 'staff')) {
            return false;
        }

        // Checked in `MaintenanceController::destroy()`; only admins pass via `before()`.
        return false; // Handled by admin in before
    }
}

