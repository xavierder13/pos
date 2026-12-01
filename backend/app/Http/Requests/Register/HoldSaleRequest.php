<?php

namespace App\Http\Requests\Register;

use Illuminate\Foundation\Http\FormRequest;

// POST /register/held: a parked ticket (the register's own payload shape) with a client ULID.
class HoldSaleRequest extends FormRequest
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
            'id' => ['required', 'ulid'],
            'terminal_id' => ['required', 'integer', 'exists:terminals,id'],
            'label' => ['nullable', 'string', 'max:100'],
            'payload' => ['required', 'array'],
            'payload.lines' => ['required', 'array', 'min:1', 'max:300'],
            'total' => ['required', 'integer', 'min:0'],
        ];
    }
}
