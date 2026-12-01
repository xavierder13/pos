<?php

namespace App\Http\Requests\Shifts;

use Illuminate\Foundation\Http\FormRequest;

// POST /shifts: open a shift on a terminal; opening_float in centavos.
class OpenShiftRequest extends FormRequest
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
            'terminal_id' => ['required', 'integer', 'exists:terminals,id'],
            'opening_float' => ['required', 'integer', 'min:0', 'max:99999999999'],
        ];
    }
}
