<?php

namespace App\Http\Requests\Shifts;

use Illuminate\Foundation\Http\FormRequest;

// POST /shifts/{shift}/close: the counted cash (centavos) and notes.
class CloseShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // the route's `permission:` middleware decides
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'counted_cash' => ['required', 'integer', 'min:0', 'max:99999999999'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
