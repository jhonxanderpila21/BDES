<?php

// FormRequest namespace for HTTP validation classes.
namespace App\Http\Requests;

// Service defining valid operational supply units (`Liters`, `Units`) and status rules.
use App\Services\AssetNeedStatusService;
// Laravel base FormRequest class.
use Illuminate\Foundation\Http\FormRequest;
// Validation rule builder used for `Rule::in(...)` enum checks.
use Illuminate\Validation\Rule;

/**
 * Authorizes and validates creation of `AssetNeed` operational supply/refill records
 * (plus optional receipt attachments) for `AssetNeedController::store()`.
 */
class StoreAssetNeedRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // Deny read-only `viewer` and `staff` accounts (`User::isViewer()` / `User::hasRole()`) with HTTP 403.
        if ($this->user() && ($this->user()->isViewer() || $this->user()->hasRole('viewer', 'staff'))) {
            return false;
        }

        // Allow authorized operational users to create asset needs.
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        // Validate supply threshold fields and merge shared receipt upload rules from `App\Services\ReceiptService`.
        return array_merge([
            'asset_id'         => ['required', 'exists:assets,id'], // Must reference an existing record in `assets`.
            'requirement'      => ['required', 'string', 'max:255'], // Name/description of the consumable or refill requirement.
            'unit'             => ['required', Rule::in(AssetNeedStatusService::units())], // Must match allowed units (`Liters`, `Units`).
            'maximum_capacity' => ['required', 'numeric', 'min:0.01'], // Positive upper capacity bound.
            'minimum_level'    => ['required', 'numeric', 'min:0', 'lt:maximum_capacity'], // Threshold below which maintenance/refill is triggered; strictly < max.
            'current_level'    => ['required', 'numeric', 'min:0', 'lte:maximum_capacity'], // Current stock/fill level; cannot exceed max capacity.
        ], \App\Services\ReceiptService::rules());
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        // Combine threshold comparison messages with standardized receipt messages from `ReceiptService`.
        return array_merge([
            'minimum_level.lt'  => 'The minimum level must be less than the maximum capacity.',
            'current_level.lte' => 'The current level cannot exceed the maximum capacity.',
        ], \App\Services\ReceiptService::messages());
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator): void
    {
        // Register a post-rule validation hook to enforce domain restrictions based on the target asset.
        $validator->after(function ($validator) {
            if ($this->asset_id) {
                // Eager-load the asset's `type` relationship to inspect both asset type and asset name.
                $asset = \App\Models\Asset::with('type')->find($this->asset_id);
                if ($asset) {
                    $typeName = strtolower($asset->type->name ?? '');
                    $assetName = strtolower($asset->name ?? '');
                    // Reject fire extinguishers because they are tracked via maintenance schedules rather than consumable refill needs.
                    if (str_contains($typeName, 'fire extinguisher') || str_contains($assetName, 'fire extinguisher')) {
                        $validator->errors()->add('asset_id', 'Fire extinguishers cannot have operational supplies or refill specifications assigned.');
                    }
                }
            }
        });
    }
}
