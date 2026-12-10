<?php

// Declare the HTTP FormRequest namespace for incident/damage report creation.
namespace App\Http\Requests;

// Import ReportedAssetService to retrieve allowed reported_type constants.
use App\Services\ReportedAssetService;
// Import Laravel's base FormRequest for authorization, sanitization, and validation.
use Illuminate\Foundation\Http\FormRequest;
// Import Rule builder for validating reported_type against ReportedAssetService::reportedTypes().
use Illuminate\Validation\Rule;

/**
 * FormRequest validating creation of a new ReportedAsset incident record.
 *
 * Consumed by ReportedAssetController::store() via POST /reported-assets (route: reported-assets.store),
 * sanitizes text fields prior to validation, and merges ReceiptService upload rules.
 */
class StoreReportedAssetRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Blocks unauthenticated users, viewers, and staff roles while allowing other authenticated users.
     */
    public function authorize(): bool
    {
        // Retrieve the authenticated App\Models\User from the request context.
        $user = $this->user();
        // Deny access if there is no user or if the user holds a viewer or staff role.
        if (!$user || $user->isViewer() || $user->hasRole('viewer', 'staff')) {
            return false;
        }

        // Permit all other authenticated operational roles to submit an asset report.
        return true;
    }

    /**
     * Sanitize incoming text inputs and supply a default reported_date before validation runs.
     */
    protected function prepareForValidation(): void
    {
        // Strip HTML tags and surrounding whitespace, and default reported_date to today when omitted.
        $this->merge([
            // Sanitize incident location string to prevent stored HTML/script markup.
            'location'      => strip_tags(trim($this->location ?? '')),
            // Sanitize optional detailed incident description text.
            'description'   => strip_tags(trim($this->description ?? '')),
            // Sanitize optional recommended or taken action text.
            'action'        => strip_tags(trim($this->action ?? '')),
            // Preserve provided reported_date or fall back to today's Y-m-d date.
            'reported_date' => $this->filled('reported_date') ? $this->reported_date : now()->format('Y-m-d'),
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Merges ReportedAsset field constraints with shared ReceiptService proof-of-cost rules.
     */
    public function rules(): array
    {
        // Combine report payload validation rules with ReceiptService receipt upload rules.
        return array_merge([
            // Require a valid asset ID referencing the assets table (App\Models\Asset).
            'asset_id'            => ['required', 'exists:assets,id'],
            // Require a valid incident category from ReportedAssetService::reportedTypes().
            'reported_type'       => ['required', Rule::in(ReportedAssetService::reportedTypes())],
            // Require the incident location string up to 255 characters.
            'location'            => ['required', 'string', 'max:255'],
            // Allow optional free-text incident description.
            'description'         => ['nullable', 'string'],
            // Allow optional short action note up to 255 characters.
            'action'              => ['nullable', 'string', 'max:255'],
            // Allow optional reported_date (prepared above), validated as a date not in the future.
            'reported_date'       => ['nullable', 'date', 'before_or_equal:today'],
            // Allow optional array of assigned personnel user IDs.
            'personnel'           => ['nullable', 'array'],
            // Ensure each assigned personnel ID exists in the users table (App\Models\User).
            'personnel.*'         => ['exists:users,id'],
            // Allow optional boolean flag to confirm the report immediately upon creation.
            'confirm_immediately' => ['nullable', 'boolean'],
        // Append optional receipt upload and receipt_reference_number validation rules.
        ], \App\Services\ReceiptService::rules());
    }

    /**
     * Get custom messages for validator errors.
     *
     * Reuses ReceiptService::messages() for consistent receipt upload error messages.
     */
    public function messages(): array
    {
        // Return custom validation error messages defined in ReceiptService.
        return \App\Services\ReceiptService::messages();
    }
}
