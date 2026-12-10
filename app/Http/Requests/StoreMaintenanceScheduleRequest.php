<?php

// Declare the HTTP FormRequest namespace for preventive maintenance schedule validation.
namespace App\Http\Requests;

// Import MaintenanceScheduleService to retrieve the canonical list of allowed interval types.
use App\Services\MaintenanceScheduleService;
// Import Laravel's base FormRequest for authorization and validation lifecycle hooks.
use Illuminate\Foundation\Http\FormRequest;
// Import Rule builder to validate interval_type against MaintenanceScheduleService::intervalTypes().
use Illuminate\Validation\Rule;

/**
 * FormRequest validating creation of a new preventive MaintenanceSchedule record.
 *
 * Consumed by MaintenanceScheduleController::store() via the POST /maintenance-schedules route
 * (route name: maintenance-schedules.store) and paired with ReceiptService for proof-of-cost uploads.
 */
class StoreMaintenanceScheduleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Denies unauthenticated users, viewers, and staff; permits administrators and
     * designated inventory, maintenance, or BDRRMC officers.
     */
    public function authorize(): bool
    {
        // Resolve the currently authenticated App\Models\User instance from the request.
        $user = $this->user();
        // Block guests, read-only viewers, and general staff from creating maintenance schedules.
        if (!$user || $user->isViewer() || $user->hasRole('viewer', 'staff')) {
            return false;
        }
        // Allow only administrators or specialized inventory/maintenance/BDRRMC officers.
        return $user->isAdmin() || $user->hasRole('inventory_officer', 'maintenance_officer', 'bdrrmc_officer');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Validates core schedule fields and merges shared receipt upload rules from ReceiptService.
     */
    public function rules(): array
    {
        // Merge schedule-specific validation rules with shared ReceiptService proof-of-cost rules.
        return array_merge([
            // Require a valid existing asset record in the assets table (App\Models\Asset).
            'asset_id' => ['required', 'exists:assets,id'],
            // Require a descriptive task name up to 255 characters for the maintenance schedule.
            'maintenance_task' => ['required', 'string', 'max:255'],
            // Restrict interval_type to values defined by MaintenanceScheduleService::intervalTypes() (Monthly, Quarterly, Yearly).
            'interval_type' => ['required', Rule::in(MaintenanceScheduleService::intervalTypes())],
            // Require a positive integer interval in days (minimum 1 day) to compute next_due_date.
            'interval_days' => ['required', 'integer', 'min:1'],
            // Require a valid date on or before today as the baseline last_maintenance_date.
            'last_maintenance_date' => ['required', 'date', 'before_or_equal:today'],
        // Append optional receipt file array and receipt_reference_number validation rules.
        ], \App\Services\ReceiptService::rules());
    }

    /**
     * Get custom messages for validator errors.
     *
     * Delegates receipt validation error phrasing to ReceiptService::messages().
     */
    public function messages(): array
    {
        // Return standardized error messages for uploaded receipt files and reference numbers.
        return \App\Services\ReceiptService::messages();
    }
}
