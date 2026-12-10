<?php

// FormRequest namespace for HTTP validation classes.
namespace App\Http\Requests;

// Laravel base FormRequest class.
use Illuminate\Foundation\Http\FormRequest;

/**
 * Authorizes, sanitizes, and validates creation of `AssetAccessory` records
 * (plus optional proof-of-cost receipt uploads) for `AssetAccessoryController::store()`.
 */
class StoreAssetAccessoryRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // Resolve the currently authenticated user.
        $user = $this->user();
        // Block read-only viewer/staff roles (`User::isViewer()` / `User::hasRole()`) with HTTP 403.
        if ($user && ($user->isViewer() || $user->hasRole('viewer', 'staff'))) {
            return false;
        }

        // Permit administrators and inventory/maintenance officers to create asset accessories.
        return true;
    }

    /**
     * Clean input formatting before running validation rules.
     */
    protected function prepareForValidation(): void
    {
        // Read raw `unit_cost` input (which may contain currency symbols or thousands separators).
        $unitCost = $this->unit_cost;
        if (is_string($unitCost)) {
            // Strip commas, Peso/Dollar signs, 'PHP', and spaces so numeric validation succeeds.
            $unitCost = trim(str_replace([',', '₱', '$', 'PHP', ' '], '', $unitCost));
        }

        // Merge sanitized `accessory_name` (stripped of HTML tags) and normalized `unit_cost` back into the request.
        $this->merge([
            'accessory_name' => strip_tags(trim($this->accessory_name ?? '')),
            'unit_cost'      => $unitCost,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        // Validate accessory fields and merge shared receipt upload rules from `App\Services\ReceiptService`.
        return array_merge([
            'asset_id' => ['required', 'exists:assets,id'], // Must reference an existing record in `assets`.
            'accessory_name' => ['required', 'string', 'max:255'], // Required accessory title up to 255 characters.
            'quantity' => ['required', 'integer', 'min:0'], // Non-negative whole-number stock quantity.
            'unit_cost' => ['required', 'numeric', 'min:0'], // Non-negative numeric cost per unit.
        ], \App\Services\ReceiptService::rules());
    }

    /**
     * Return custom validation error messages for uploaded receipt attachments.
     */
    public function messages(): array
    {
        // Reuse standardized receipt upload messages (`max`, `mimes`, `file`, `receipt_reference_number.regex`) from `ReceiptService`.
        return \App\Services\ReceiptService::messages();
    }
}
