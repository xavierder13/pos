<?php

namespace App\Http\Requests\Auth;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

// the signed-in user's own name, password and POS PIN (manager override at the till)
class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // a new password needs the current one
            'current_password' => ['required_with:password,pos_pin', 'nullable', 'current_password:sanctum'],
            'password' => ['nullable', 'confirmed', Password::min(8),
                // a forced or expired change needs a different password
                function (string $attribute, mixed $value, Closure $fail) {
                    $user = $this->user();
                    if ($value && $user?->requiresPasswordChange() && Hash::check($value, $user->password)) {
                        $fail('Choose a password different from your current one.');
                    }
                }],
            // a new PIN (4–8 digits) needs the current password too; clear_pos_pin removes it
            'pos_pin' => ['nullable', 'digits_between:4,8', 'confirmed'],
            'clear_pos_pin' => ['sometimes', 'boolean'],
        ];
    }
}
