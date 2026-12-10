<?php

// Declare the HTTP FormRequest namespace for updating reported asset incident records.
namespace App\Http\Requests;

// Import ReportedAssetService to retrieve canonical reported_type values.
use App\Services\ReportedAssetService;
// Import Laravel's base FormRequest class for authorization, input normalization, and validation.
use Illuminate\Foundation\Http\FormRequest;
// Import Rule builder to constrain reported_type against ReportedAssetService::reportedTypes().
use Illuminate\Validation\Rule;

/**
 * FormRequest validating updates to an existing ReportedAsset record.
 *
 * Consumed by ReportedAssetController::update() via PUT/PATCH /reported-assets/{reported_asset}
 * (route name: reported-assets.update). Sanitizes text fields and preserves existing reported_date.
 */
class UpdateReportedAssetRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Denies unauthenticated requests, viewers, and staff; allows other authenticated users.
     */
    public function authorize(): bool
    {
        // Retrieve the authenticated App\Models\User from the request context.
        $user = $this->user();
        // Block guests, viewer accounts, and staff roles from editing incident reports.
        if (!$user || $user->isViewer() || $user->hasRole('viewer', 'staff')) {
            return false;
        }

        // Permit authorized roles to proceed to input preparation and validation.
        return true;
    }

    /**
     * Sanitize text inputs and fall back to the existing model's reported_date when omitted.
     */
    protected function prepareForValidation(): void
    {
        // Strip HTML tags/whitespace and ensure reported_date has a fallback before date comparison rules run.
        $this->merge([
            // Sanitize reported location text.
            'location'      => strip_tags(trim($this->location ?? '')),
            // Sanitize optional incident description text.
            'description'   => strip_tags(trim($this->description ?? '')),
            // Sanitize optional action taken/planned text.
            'action'        => strip_tags(trim($this->action ?? '')),
            // Keep submitted reported_date, or fall back to the route-bound ReportedAsset's date or today.
            'reported_date' => $this->filled('reported_date') ? $this->reported_date : ($this->route('reported_asset')?->reported_date?->format('Y-m-d') ?? now()->format('Y-m-d')),
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Validates core report fields, chronological resolution date, and assigned personnel IDs.
     */
    public function rules(): array
    {
        // Return validation rules for updating an existing ReportedAsset record.
        return [
            // Require a valid asset ID referencing the assets table (App\Models\Asset).
            'asset_id'      => ['required', 'exists:assets,id'],
            // Require reported_type to match one of ReportedAssetService::reportedTypes().
            'reported_type' => ['required', Rule::in(ReportedAssetService::reportedTypes())],
            // Require location string up to 255 characters.
            'location'      => ['required', 'string', 'max:255'],
            // Allow optional incident description text.
            'description'   => ['nullable', 'string'],
            // Allow optional action summary up to 255 characters.
            'action'        => ['nullable', 'string', 'max:255'],
            // Validate reported_date (prepared above) as a date not in the future.
            'reported_date' => ['nullable', 'date', 'before_or_equal:today'],
            // Allow optional resolved_date, ensuring it is not earlier than reported_date.
            'resolved_date' => ['nullable', 'date', 'after_or_equal:reported_date'],
            // Allow optional array of assigned personnel user IDs.
            'personnel'     => ['nullable', 'array'],
            // Ensure every assigned personnel ID exists in the users table (App\Models\User).
            'personnel.*'   => ['exists:users,id'],
        ];
    }
}
