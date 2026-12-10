<?php

// Declare the HTTP FormRequest namespace for updating asset accessory records.
namespace App\Http\Requests;

// Import Laravel's base FormRequest class for authorization, input preparation, and validation.
use Illuminate\Foundation\Http\FormRequest;

/**
 * FormRequest validating updates to an existing App\Models\AssetAccessory record.
 *
 * Consumed by AssetAccessoryController::update() via PUT/PATCH /asset-accessories/{asset_accessory}
 * (route name: asset-accessories.update) after normalizing currency formatting and text input.
 */
class UpdateAssetAccessoryRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Denies viewer and staff roles; permits authenticated non-viewer/non-staff users.
     */
    public function authorize(): bool
    {
        // Resolve the authenticated user from the request (if present).
        $user = $this->user();
        // Reject viewer and staff users from modifying asset accessories.
        if ($user && ($user->isViewer() || $user->hasRole('viewer', 'staff'))) {
            return false;
        }

        // Allow request to proceed to validation (controller also enforces auth middleware).
        return true;
    }

    /**
     * Normalize currency strings on unit_cost and sanitize accessory_name prior to validation.
     */
    protected function prepareForValidation(): void
    {
        // Read raw unit_cost input, which may arrive with currency symbols or thousands separators.
        $unitCost = $this->unit_cost;
        // Strip commas, currency symbols/codes, and spaces when unit_cost is submitted as a string.
        if (is_string($unitCost)) {
            $unitCost = trim(str_replace([',', '₱', '$', 'PHP', ' '], '', $unitCost));
        }

        // Merge cleaned values back onto the request so numeric and string rules evaluate clean data.
        $this->merge([
            // Remove HTML tags and leading/trailing spaces from the accessory name.
            'accessory_name' => strip_tags(trim($this->accessory_name ?? '')),
            // Replace raw unit_cost with the stripped numeric string.
            'unit_cost'      => $unitCost,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Enforces valid parent asset reference, accessory name, non-negative quantity, and unit cost.
     */
    public function rules(): array
    {
        // Return validation rules matching AssetAccessory fillable attributes.
        return [
            // Require a valid parent asset ID in the assets table (App\Models\Asset).
            'asset_id' => ['required', 'exists:assets,id'],
            // Require the accessory display name up to 255 characters.
            'accessory_name' => ['required', 'string', 'max:255'],
            // Require a non-negative integer stock quantity.
            'quantity' => ['required', 'integer', 'min:0'],
            // Require a non-negative numeric unit cost (validated after currency stripping).
            'unit_cost' => ['required', 'numeric', 'min:0'],
        ];
    }
}
