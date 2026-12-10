<?php

// FormRequest namespace for HTTP request validation classes.
namespace App\Http\Requests;

// User Eloquent model referenced by unique table validation rules.
use App\Models\User;
// Validation rule contract used in PHPDoc annotations.
use Illuminate\Contracts\Validation\ValidationRule;
// Laravel base FormRequest class.
use Illuminate\Foundation\Http\FormRequest;
// Rule builder used for `Rule::unique(...)` with current-user exclusion.
use Illuminate\Validation\Rule;

/**
 * Validates and sanitizes profile updates submitted to `ProfileController::update()`.
 */
class ProfileUpdateRequest extends FormRequest
{
    /**
     * Sanitize and normalize profile fields before validation rules execute.
     */
    protected function prepareForValidation(): void
    {
        // Read all incoming request inputs into a mutable array.
        $input = $this->all();

        // Backward compatibility: if only a single `name` string was sent, split it into `first_name` and `last_name`.
        if (empty($input['first_name']) && !empty($input['name'])) {
            // Split trimmed full name on spaces.
            $parts = explode(' ', trim($input['name']));
            if (count($parts) === 1) {
                // Single-word name populates both `first_name` and `last_name`.
                $input['first_name'] = $parts[0];
                $input['last_name'] = $parts[0];
            } else {
                // Use the final token as `last_name` and join preceding tokens as `first_name`.
                $input['last_name'] = array_pop($parts);
                $input['first_name'] = implode(' ', $parts);
            }
        }

        // Strip HTML tags and surrounding whitespace from each structured name component.
        foreach (['first_name', 'middle_name', 'last_name', 'suffix'] as $f) {
            if (isset($input[$f])) {
                $input[$f] = strip_tags(trim($input[$f]));
            }
        }

        // Sanitize the display `name` string if provided.
        $input['name'] = strip_tags(trim($input['name'] ?? ''));
        // Normalize non-empty `username` to trimmed, tag-free lowercase; convert empty values to null.
        $input['username'] = !empty($input['username']) ? strtolower(trim(strip_tags($input['username']))) : null;
        // Normalize `email` to trimmed lowercase for consistent unique checks and storage.
        $input['email'] = strtolower(trim($input['email'] ?? ''));

        // Replace request input values with the sanitized array before `rules()` evaluates them.
        $this->merge($input);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // Unicode-aware regex permitting letters, spaces, hyphens, apostrophes, periods, and Spanish/Filipino accented characters.
        $nameRegex = '/^[a-zA-Z\s\-\'\.ñÑáéíóúÁÉÍÓÚ]+$/u';

        // Return field validation rules consumed by `ProfileController::update()` via `$request->validated()`.
        return [
            'first_name' => ['nullable', 'string', 'max:50', 'regex:' . $nameRegex],
            'middle_name' => ['nullable', 'string', 'max:50', 'regex:' . $nameRegex],
            'last_name' => ['nullable', 'string', 'max:50', 'regex:' . $nameRegex],
            'suffix' => ['nullable', 'string', 'max:20'],
            'name' => ['nullable', 'string', 'max:255'],
            'username' => [
                'nullable',
                'string',
                'max:50',
                'alpha_dash:ascii', // Restrict usernames to ASCII letters, numbers, dashes, and underscores.
                Rule::unique(User::class)->ignore($this->user()->id), // Allow keeping the current user's own username.
            ],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id), // Allow keeping the current user's own email.
            ],
        ];
    }
}
