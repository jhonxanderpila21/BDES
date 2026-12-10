<?php

// Declare the HTTP FormRequest namespace for updating asset operational need records.
namespace App\Http\Requests;

// Import AssetNeedStatusService to validate allowed measurement units.
use App\Services\AssetNeedStatusService;
// Import Laravel's base FormRequest class for authorization and validation hooks.
use Illuminate\Foundation\Http\FormRequest;
// Import Rule builder to constrain unit values via AssetNeedStatusService::units().
use Illuminate\Validation\Rule;

/**
 * FormRequest validating updates to an App\Models\AssetNeed record.
 *
 * Consumed by AssetNeedController::update() via PUT/PATCH /asset-needs/{asset_need}
 * (route name: asset-needs.update). Enforces capacity bounds and excludes fire extinguishers.
 */
class UpdateAssetNeedRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Denies viewer and staff users from modifying asset operational needs.
     */
    public function authorize(): bool
    {
        // Reject viewer and staff roles when an authenticated user is present.
        if ($this->user() && ($this->user()->isViewer() || $this->user()->hasRole('viewer', 'staff'))) {
            return false;
        }

        // Allow authorized operational and admin roles to update the record.
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Validates asset reference, requirement label, unit, and relative capacity/level thresholds.
     */
    public function rules(): array
    {
        // Return rules ensuring levels remain consistent relative to maximum_capacity.
        return [
            // Require a valid parent asset in the assets table (App\Models\Asset).
            'asset_id'         => ['required', 'exists:assets,id'],
            // Require the operational requirement description up to 255 characters.
            'requirement'      => ['required', 'string', 'max:255'],
            // Restrict measurement unit to canonical values from AssetNeedStatusService::units().
            'unit'             => ['required', Rule::in(AssetNeedStatusService::units())],
            // Require a strictly positive maximum capacity (at least 0.01).
            'maximum_capacity' => ['required', 'numeric', 'min:0.01'],
            // Require a non-negative minimum threshold strictly less than maximum_capacity.
            'minimum_level'    => ['required', 'numeric', 'min:0', 'lt:maximum_capacity'],
            // Require a non-negative current level that does not exceed maximum_capacity.
            'current_level'    => ['required', 'numeric', 'min:0', 'lte:maximum_capacity'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * Provides clear domain messages for capacity comparison rule failures.
     */
    public function messages(): array
    {
        // Map relational comparison rules to user-facing validation messages.
        return [
            // Clarify why minimum_level failed the 'lt:maximum_capacity' rule.
            'minimum_level.lt'  => 'The minimum level must be less than the maximum capacity.',
            // Clarify why current_level failed the 'lte:maximum_capacity' rule.
            'current_level.lte' => 'The current level cannot exceed the maximum capacity.',
        ];
    }

    /**
     * Configure the validator instance.
     *
     * Adds an after-validation hook preventing fire extinguisher assets from being assigned
     * operational supply/refill requirements.
     */
    public function withValidator($validator): void
    {
        // Register post-rule callback to inspect the referenced Asset and its AssetType.
        $validator->after(function ($validator) {
            // Only query the asset if an asset_id was provided in the request.
            if ($this->asset_id) {
                // Eager load the AssetType relation to check both type name and asset name.
                $asset = \App\Models\Asset::with('type')->find($this->asset_id);
                // Proceed if the referenced Asset record exists.
                if ($asset) {
                    // Normalize type name and asset name to lowercase for case-insensitive matching.
                    $typeName = strtolower($asset->type->name ?? '');
                    $assetName = strtolower($asset->name ?? '');
                    // Reject fire extinguishers because they are tracked via preventive maintenance, not supply needs.
                    if (str_contains($typeName, 'fire extinguisher') || str_contains($assetName, 'fire extinguisher')) {
                        $validator->errors()->add('asset_id', 'Fire extinguishers cannot have operational supplies or refill specifications assigned.');
                    }
                }
            }
        });
    }
}
