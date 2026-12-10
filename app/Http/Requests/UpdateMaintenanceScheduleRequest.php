<?php

// Declare the HTTP FormRequest namespace for updating preventive maintenance schedules.
namespace App\Http\Requests;

// Import MaintenanceScheduleService to retrieve the canonical list of interval types.
use App\Services\MaintenanceScheduleService;
// Import Laravel's base FormRequest class for authorization and validation.
use Illuminate\Foundation\Http\FormRequest;
// Import Rule builder to validate interval_type against MaintenanceScheduleService::intervalTypes().
use Illuminate\Validation\Rule;

/**
 * FormRequest validating updates to an existing MaintenanceSchedule record.
 *
 * Consumed by MaintenanceScheduleController::update() via PUT/PATCH
 * /maintenance-schedules/{maintenance_schedule} (route name: maintenance-schedules.update).
 */
class UpdateMaintenanceScheduleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Denies guests, viewers, and staff; permits administrators and inventory,
     * maintenance, or BDRRMC officers.
     */
    public function authorize(): bool
    {
        // Retrieve the authenticated App\Models\User instance from the request.
        $user = $this->user();
        // Deny unauthenticated requests, read-only viewers, and general staff members.
        if (!$user || $user->isViewer() || $user->hasRole('viewer', 'staff')) {
            return false;
        }
        // Grant permission only to administrators or designated officer roles.
        return $user->isAdmin() || $user->hasRole('inventory_officer', 'maintenance_officer', 'bdrrmc_officer');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Validates core schedule fields needed to recalculate next_due_date and status.
     */
    public function rules(): array
    {
        // Return validation rules for updating an existing MaintenanceSchedule model.
        return [
            // Require a valid asset ID in the assets table (App\Models\Asset).
            'asset_id' => ['required', 'exists:assets,id'],
            // Require a task description up to 255 characters.
            'maintenance_task' => ['required', 'string', 'max:255'],
            // Restrict interval_type to canonical values from MaintenanceScheduleService::intervalTypes().
            'interval_type' => ['required', Rule::in(MaintenanceScheduleService::intervalTypes())],
            // Require a positive integer day interval (minimum 1 day).
            'interval_days' => ['required', 'integer', 'min:1'],
            // Require a valid last_maintenance_date on or before today.
            'last_maintenance_date' => ['required', 'date', 'before_or_equal:today'],
        ];
    }
}
