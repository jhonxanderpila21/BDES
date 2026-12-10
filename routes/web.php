<?php
// Primary HTTP web route definitions for the BDES application, registered in bootstrap/app.php.
// Every route here receives the 'web' middleware group (including EnsureUserIsActive and EnsurePhoneVerifiedAndPasswordChanged).

// Import application controllers handling pages, resources, reports, and API-like endpoints.
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\AssetController;
use App\Http\Controllers\AssetCategoryController;
use App\Http\Controllers\AssetTypeController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\AccessoryController;
use App\Http\Controllers\DeploymentController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\ReturnController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\MaintenanceScheduleController;
use App\Http\Controllers\InspectionController;
use App\Http\Controllers\OperationalRequirementController;
use App\Http\Controllers\AssetNeedController;
use App\Http\Controllers\AssetAccessoryController;
use App\Http\Controllers\ReportedAssetController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\AssetDocumentController;
use App\Http\Controllers\AssetHistoryController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\AssetDepreciationController;
use App\Http\Controllers\AssetSalvageController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ArchivedRecordController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\GeneralSearchController;
// Route facade for declaring GET, POST, PUT, PATCH, DELETE, and resource routes.
use Illuminate\Support\Facades\Route;

// Public routes
// Root entry point: redirect visitors to the 'dashboard' route (which triggers login if unauthenticated).
Route::get('/', function () {
    return redirect()->route('dashboard');
});

// Admin routes - requires authentication ('auth' middleware) before any BDES module can be accessed.
Route::middleware(['auth'])->group(function () {
    
    // Dashboard: renders executive KPIs, operational alerts, audit trail, and category chart (DashboardController::index -> views/dashboard/index.blade.php).
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Foundation Modules (Admin only): restricted via RoleMiddleware ('role' alias in bootstrap/app.php) to administrator and barangay_captain roles.
    Route::middleware(['role:administrator,barangay_captain'])->group(function () {
        // Restore a soft-deleted/archived User record by ID.
        Route::patch('/users/{id}/restore', [UserController::class, 'restore'])->name('users.restore');
        // AJAX endpoint suggesting unique username/credentials for the Add User modal.
        Route::get('/users/suggest-credentials', [UserController::class, 'suggestCredentials'])->name('users.suggest-credentials');
        // Standard CRUD routes (index, create, store, show, edit, update, destroy) for User management.
        Route::resource('users', UserController::class);
        // Toggle a user's active/inactive status flag without deleting the account.
        Route::patch('/users/{user}/toggle-active', [UserController::class, 'toggleActive'])->name('users.toggle-active');
        // Admin-initiated temporary password reset for a user; throttled to 10 requests per minute.
        Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password')->middleware('throttle:10,1');
        // Static Blade view displaying system roles and their permissions matrix.
        Route::get('/roles', function () {
            return view('administration.roles.index');
        })->name('roles.index');
    });

    // Asset Configuration: taxonomy (categories & types) and physical storage/deployment locations.
    // CRUD routes for AssetCategory records.
    Route::resource('asset-categories', AssetCategoryController::class);
    // CRUD routes for AssetType records.
    Route::resource('asset-types', AssetTypeController::class);
    // Relocate one or more assets to a new Location; registered before resource route so it is not treated as {location}.
    Route::post('/locations/relocate-asset', [LocationController::class, 'relocateAsset'])->name('locations.relocate-asset');
    // CRUD routes for Location records.
    Route::resource('locations', LocationController::class);

    // General Autocomplete Search: header/global search query endpoint returning matching records across modules.
    Route::get('/search/autocomplete', [GeneralSearchController::class, 'autocomplete'])->name('search.autocomplete');

    // Asset Management: core equipment registry, documents, accessories, attachments, and operational requirements.
    // Export filtered asset records (rate-limited to 60/min); placed before resource('assets') so 'export' isn't matched as {asset}.
    Route::get('/assets/export', [AssetController::class, 'export'])->name('assets.export')->middleware('throttle:60,1');
    // Live search/filter endpoint for assets (placed before resource('assets') to avoid {asset} wildcard collision).
    Route::get('/assets/search', [AssetController::class, 'search'])->name('assets.search');
    // Retire an Asset record with retirement date, reason, and authorizing user.
    Route::post('/assets/{asset}/retire', [AssetController::class, 'retire'])->name('assets.retire');
    // Upload and attach a digital document (AssetDocument) to a specific Asset.
    Route::post('/assets/{asset}/documents', [AssetDocumentController::class, 'store'])->name('assets.documents.store');
    // Stream/preview an AssetDocument inline in the browser.
    Route::get('/documents/{document}/view', [AssetDocumentController::class, 'view'])->name('assets.documents.view');
    // Force-download an AssetDocument file attachment.
    Route::get('/documents/{document}/download', [AssetDocumentController::class, 'download'])->name('assets.documents.download');
    // Delete an AssetDocument record and its underlying stored file.
    Route::delete('/documents/{document}', [AssetDocumentController::class, 'destroy'])->name('assets.documents.destroy');
    // Standard CRUD routes for Asset records.
    Route::resource('assets', AssetController::class);
    // Standard CRUD routes for catalog Accessory items (App\Models\Accessory).
    Route::resource('accessories', AccessoryController::class);
    // Standard CRUD routes for asset physical Attachment records.
    Route::resource('attachments', AttachmentController::class);
    // Standard CRUD routes for OperationalRequirement consumables/supplies.
    Route::resource('operational-requirements', OperationalRequirementController::class);
    // Increase stock/level of an OperationalRequirement record.
    Route::post('/operational-requirements/{operationalRequirement}/refill', [OperationalRequirementController::class, 'refill'])->name('operational-requirements.refill');
    // Deduct/consume stock from an OperationalRequirement record.
    Route::post('/operational-requirements/{operationalRequirement}/consume', [OperationalRequirementController::class, 'consume'])->name('operational-requirements.consume');

    // Asset Needs: tracking required parts or supply needs linked to assets.
    // Standard CRUD routes for AssetNeed records.
    Route::resource('asset-needs', AssetNeedController::class);
    // Record replenishment of an AssetNeed item.
    Route::post('asset-needs/{asset_need}/replenish', [AssetNeedController::class, 'replenish'])->name('asset-needs.replenish');

    // Asset Accessories: per-asset accessory inventory tracking (App\Models\AssetAccessory).
    // Increment or decrement accessory quantity (triggers AssetAccessoryService::deriveStatus via model boot hook).
    Route::post('asset-accessories/{asset_accessory}/adjust-quantity', [AssetAccessoryController::class, 'adjustQuantity'])->name('asset-accessories.adjust-quantity');
    // Index, store, show, update, and destroy routes (modals replace standalone create/edit views).
    Route::resource('asset-accessories', AssetAccessoryController::class)->except(['create', 'edit']);

    // Operations (Deployments & Returns): issuing assets to personnel/locations and logging returns.
    // Historical deployments listing; registered before resource('deployment') so 'history' isn't treated as {deployment}.
    Route::get('deployment/history', [DeploymentController::class, 'history'])->name('deployment.history');
    // Process returning an actively deployed asset directly from a Deployment record.
    Route::post('deployment/{deployment}/return', [DeploymentController::class, 'returnAsset'])->name('deployment.return');
    // Standard CRUD routes for Deployment records.
    Route::resource('deployment', DeploymentController::class);
    // Standard CRUD routes for AssetReturn records via ReturnController.
    Route::resource('returns', ReturnController::class);
    
    // Maintenance Schedules (Preventive Maintenance): recurring maintenance intervals per asset.
    // Mark a scheduled preventive maintenance occurrence as completed and advance its next due date.
    Route::post('maintenance-schedules/{maintenance_schedule}/complete', [MaintenanceScheduleController::class, 'complete'])->name('maintenance-schedules.complete');
    // Index, store, show, update, and destroy routes (create/edit handled via modals).
    Route::resource('maintenance-schedules', MaintenanceScheduleController::class)->except(['create', 'edit']);

    // Reported Assets: incident/damage/missing equipment reports and workflow transitions.
    // Confirm a pending ReportedAsset entry to move it into active review/processing.
    Route::post('reported-assets/{reported_asset}/confirm', [ReportedAssetController::class, 'confirmReport'])->name('reported-assets.confirm');
    // Assign responsible personnel to investigate or resolve a ReportedAsset.
    Route::post('reported-assets/{reported_asset}/assign-personnel', [ReportedAssetController::class, 'assignPersonnel'])->name('reported-assets.assign-personnel');
    // Transition a ReportedAsset workflow status (validated by ReportedAssetService).
    Route::post('reported-assets/{reported_asset}/change-status', [ReportedAssetController::class, 'changeStatus'])->name('reported-assets.change-status');
    // Standard CRUD routes for ReportedAsset records.
    Route::resource('reported-assets', ReportedAssetController::class);

    // Maintenance & Inspection Hub: corrective/scheduled work orders and equipment inspections.
    // Confirm a Maintenance work order.
    Route::post('maintenance/{maintenance}/confirm', [MaintenanceController::class, 'confirmMaintenance'])->name('maintenance.confirm');
    // Assign personnel/technician to a Maintenance work order.
    Route::post('maintenance/{maintenance}/assign-personnel', [MaintenanceController::class, 'assignPersonnel'])->name('maintenance.assign-personnel');
    // Complete a Maintenance work order, recording replaced parts, costs, and receipts.
    Route::post('maintenance/{maintenance}/complete', [MaintenanceController::class, 'complete'])->name('maintenance.complete');
    // Standard CRUD routes for Maintenance records.
    Route::resource('maintenance', MaintenanceController::class);
    // Standard CRUD routes for Inspection records.
    Route::resource('inspection', InspectionController::class);

    // Asset Financials & Valuation (Admin Only): COA-aligned expense, depreciation, salvage, reports, and archives.
    Route::middleware(['role:administrator,barangay_captain'])->group(function () {
        // Redirect base /financials path to the Expenses ledger view.
        Route::redirect('/financials', '/financials/expenses')->name('financials.index');
        // Export expense records (rate-limited to 60/min).
        Route::get('/financials/expenses/export', [ExpenseController::class, 'export'])->name('financials.expenses.export')->middleware('throttle:60,1');
        // Display the consolidated Expenses page across acquisitions, maintenance, and accessories.
        Route::get('/financials/expenses', [ExpenseController::class, 'index'])->name('financials.expenses');

        // Export asset depreciation schedule (rate-limited to 60/min).
        Route::get('/financials/depreciation/export', [AssetDepreciationController::class, 'export'])->name('financials.depreciation.export')->middleware('throttle:60,1');
        // Update depreciation parameters (e.g., useful_life_years) for an Asset.
        Route::post('/financials/depreciation/{asset}', [AssetDepreciationController::class, 'update'])->name('financials.depreciation.update');
        // Display the COA PPE depreciation valuation table.
        Route::get('/financials/depreciation', [AssetDepreciationController::class, 'index'])->name('financials.depreciation');

        // Export salvage value report (rate-limited to 60/min).
        Route::get('/financials/salvage/export', [AssetSalvageController::class, 'export'])->name('financials.salvage.export')->middleware('throttle:60,1');
        // Update custom salvage value and salvage_notes for an Asset.
        Route::post('/financials/salvage/{asset}', [AssetSalvageController::class, 'update'])->name('financials.salvage.update');
        // Display the salvage value management view.
        Route::get('/financials/salvage', [AssetSalvageController::class, 'index'])->name('financials.salvage');

        // Reports Center (Admin Only)
        // Export generated system reports (rate-limited to 60/min).
        Route::get('/reports/export', [ReportController::class, 'export'])->name('reports.export')->middleware('throttle:60,1');
        // Render the Reports Center dashboard and filters.
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');

        // Centralized Archived Records (Admin Only): manages soft-deleted records using App\Traits\Archivable.
        // List archived records across supported modules.
        Route::get('/archived-records', [ArchivedRecordController::class, 'index'])->name('archived-records.index');
        // Inspect a specific archived record by module slug and primary key.
        Route::get('/archived-records/{module}/{id}', [ArchivedRecordController::class, 'show'])->name('archived-records.show');
        // Restore a soft-deleted record back into its active module.
        Route::post('/archived-records/{module}/{id}/restore', [ArchivedRecordController::class, 'restore'])->name('archived-records.restore');
        // Permanently delete an archived record from the database (and clean up receipts via HasReceipts).
        Route::delete('/archived-records/{module}/{id}/force-delete', [ArchivedRecordController::class, 'forceDelete'])->name('archived-records.force-delete');
    });

    // Asset History & Audit Trail (Accessible to Members & Admins)
    // Export filtered AuditLog history entries (rate-limited to 60/min).
    Route::get('/asset-history/export', [AssetHistoryController::class, 'export'])->name('asset-history.export')->middleware('throttle:60,1');
    // Display chronological asset activity and audit logs.
    Route::get('/asset-history', [AssetHistoryController::class, 'index'])->name('asset-history.index');

    // Proof-of-cost receipts (shared by every costed module using App\Models\Concerns\HasReceipts)
    // View/download an uploaded Receipt file attached via polymorphic receiptable relation.
    Route::get('/receipts/{receipt}', [\App\Http\Controllers\ReceiptController::class, 'show'])->name('receipts.show');
    // Delete a Receipt record and its stored proof-of-cost file.
    Route::delete('/receipts/{receipt}', [\App\Http\Controllers\ReceiptController::class, 'destroy'])->name('receipts.destroy');

    // Notifications Actions: in-app notification center and read-state management.
    // List notifications for the authenticated user.
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    // Mark a notification read and redirect to its associated record.
    Route::get('/notifications/{id}/view', [NotificationController::class, 'viewRecord'])->name('notifications.view-record');
    // Mark a single notification as read via AJAX/POST.
    Route::post('/notifications/mark-read', [NotificationController::class, 'markAsRead'])->name('notifications.mark-read');
    // Mark all unread notifications for the current user as read.
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllAsRead'])->name('notifications.mark-all-read');

    // Profile (from Breeze): edit account info, update details, or delete account.
    // Display the user's profile edit page.
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    // Persist profile field updates for the authenticated user.
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    // Delete the authenticated user's account after password verification.
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// Authentication routes (Breeze + OTP + first-time password routes in routes/auth.php).
require __DIR__.'/auth.php';
