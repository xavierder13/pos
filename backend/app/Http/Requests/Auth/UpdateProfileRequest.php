<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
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
            'password' => ['nullable', 'confirmed', Password::min(8)],
            // a new PIN (4–8 digits) needs the current password too; clear_pos_pin removes it
            'pos_pin' => ['nullable', 'digits_between:4,8', 'confirmed'],
            'clear_pos_pin' => ['sometimes', 'boolean'],
        ];
    }
}
