<?php

// Declare the authorization policy namespace under App\Policies.
namespace App\Policies;

// Import the Deployment model protected by this policy.
use App\Models\Deployment;
// Import the User model evaluated for active status and role-based permissions.
use App\Models\User;

/**
 * Authorization policy for `App\Models\Deployment` equipment dispatch and return operations.
 *
 * Registered in `AppServiceProvider::boot()` via `Gate::policy(Deployment::class, DeploymentPolicy::class)`
 * and enforced via `Gate::authorize(...)` in `DeploymentController` (`store`, `return`, `update`, `destroy`).
 */
class DeploymentPolicy
{
    /**
     * Perform pre-authorization checks.
     */
    public function before(User $user, string $ability): ?bool
    {
        // Deny all deployment permissions if the user's account is deactivated.
        if (!$user->is_active) {
            return false;
        }

        // Administrators and Barangay Captains (`User::isAdmin()`) are granted all deployment abilities.
        if ($user->isAdmin()) {
            return true;
        }

        // Defer to individual ability methods for non-admin active users.
        return null;
    }

    /**
     * Determine whether the user can view any deployments.
     */
    public function viewAny(User $user): bool
    {
        // All active authenticated users may view the deployments list.
        return true;
    }

    /**
     * Determine whether the user can view the deployment.
     */
    public function view(User $user, Deployment $deployment): bool
    {
        // All active authenticated users may view individual deployment details.
        return true;
    }

    /**
     * Determine whether the user can create deployments.
     */
    public function create(User $user): bool
    {
        // Allow inventory/maintenance/BDRRMC officers and Barangay Captain (`DeploymentController::store()`).
        return $user->hasRole('inventory_officer', 'maintenance_officer', 'bdrrmc_officer', 'barangay_captain');
    }

    /**
     * Determine whether the user can process returns.
     */
    public function return(User $user, Deployment $deployment): bool
    {
        // Allow inventory/maintenance/BDRRMC officers (plus admins via `before()`) to check in returned assets (`DeploymentController::returnAsset()`).
        return $user->hasRole('inventory_officer', 'maintenance_officer', 'bdrrmc_officer');
    }

    /**
     * Determine whether the user can update the deployment.
     */
    public function update(User $user, Deployment $deployment): bool
    {
        // Explicitly block read-only viewer/staff accounts from modifying deployment records.
        if ($user->isViewer() || $user->hasRole('viewer', 'staff')) {
            return false;
        }

        // Allow inventory/maintenance/BDRRMC officers (plus admins via `before()`) in `DeploymentController::update()`.
        return $user->hasRole('inventory_officer', 'maintenance_officer', 'bdrrmc_officer');
    }

    /**
     * Determine whether the user can delete the deployment record.
     */
    public function delete(User $user, Deployment $deployment): bool
    {
        // Checked in `DeploymentController::destroy()`; only admins pass via `before()`.
        return false; // Handled by admin in before
    }
}

