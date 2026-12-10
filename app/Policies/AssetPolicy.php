<?php

// Declare the authorization policy namespace under App\Policies.
namespace App\Policies;

// Import the Asset model protected by this policy.
use App\Models\Asset;
// Import the User model evaluated for active status and role-based permissions.
use App\Models\User;

/**
 * Authorization policy for `App\Models\Asset` and its attached documents.
 *
 * Registered in `AppServiceProvider::boot()` via `Gate::policy(Asset::class, AssetPolicy::class)` and
 * invoked via `Gate::authorize(...)` in `AssetController` and `AssetDocumentController`, as well as
 * `auth()->user()->can(...)` checks in `resources/views/asset-management/assets/show.blade.php`.
 */
class AssetPolicy
{
    /**
     * Perform pre-authorization checks.
     */
    public function before(User $user, string $ability): ?bool
    {
        // Inactive/deactivated user accounts are denied all Asset actions immediately.
        if (!$user->is_active) {
            return false;
        }

        // Administrators and Barangay Captains (`User::isAdmin()`) bypass per-ability restrictions.
        if ($user->isAdmin()) {
            return true;
        }

        // Return null so Laravel falls through to the specific ability method below.
        return null;
    }

    /**
     * Determine whether the user can view any assets.
     */
    public function viewAny(User $user): bool
    {
        // All active authenticated users (including read-only viewers) can list/browse assets.
        return true;
    }

    /**
     * Determine whether the user can view the asset.
     */
    public function view(User $user, Asset $asset): bool
    {
        // All active authenticated users can inspect asset details and download/view asset documents (`AssetDocumentController`).
        return true;
    }

    /**
     * Determine whether the user can create assets.
     */
    public function create(User $user): bool
    {
        // Explicitly deny read-only viewer/staff roles (`User::isViewer()`).
        if ($user->isViewer()) {
            return false;
        }

        // Permit inventory/maintenance/BDRRMC officer roles (`AssetController::create()`, `store()`).
        return $user->hasRole('inventory_officer', 'maintenance_officer', 'bdrrmc_officer');
    }

    /**
     * Determine whether the user can update the asset.
     */
    public function update(User $user, Asset $asset): bool
    {
        // Explicitly deny read-only viewer/staff roles.
        if ($user->isViewer()) {
            return false;
        }

        // Permit inventory/maintenance/BDRRMC officer roles (`AssetController::edit()`, `update()`).
        return $user->hasRole('inventory_officer', 'maintenance_officer', 'bdrrmc_officer');
    }

    /**
     * Determine whether the user can delete the asset.
     */
    public function delete(User $user, Asset $asset): bool
    {
        // Only administrator (handled in before) can permanently delete assets
        // Checked in `AssetController::destroy()`.
        return false;
    }

    /**
     * Determine whether the user can retire / decommission the asset.
     */
    public function retire(User $user, Asset $asset): bool
    {
        // Explicitly deny read-only viewer/staff roles.
        if ($user->isViewer()) {
            return false;
        }

        // Allow Barangay Captain (and Administrator via `before()`) to authorize `AssetController::retire()` (`assets.retire`).
        return $user->hasRole('barangay_captain');
    }

    /**
     * Determine whether the user can upload documents to the asset details.
     */
    public function uploadDocument(User $user, Asset $asset): bool
    {
        // Explicitly deny read-only viewer/staff roles.
        if ($user->isViewer()) {
            return false;
        }

        // Allow inventory/maintenance/BDRRMC officers (plus admins via `before()`) in `AssetDocumentController::store()` and `assets/show.blade.php`.
        return $user->hasRole('inventory_officer', 'maintenance_officer', 'bdrrmc_officer');
    }

    /**
     * Determine whether the user can delete an attached document.
     */
    public function deleteDocument(User $user, Asset $asset): bool
    {
        // Checked in `AssetDocumentController::destroy()` and `assets/show.blade.php`; only admins pass via `before()`.
        return false; // Handled by admin in before
    }
}

