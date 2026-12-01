<?php

namespace App\Http\Requests\Terminals;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// create (POST) and update (PUT) share the rules. The sequences and grand total are not fields.
class StoreTerminalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // the route's `permission:` middleware decides
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->code)) {
            $this->merge(['code' => strtoupper(trim($this->code))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:20', 'alpha_dash', Rule::unique('terminals', 'code')->ignore($this->route('terminal'))],
            'name' => ['required', 'string', 'max:255', Rule::unique('terminals', 'name')->ignore($this->route('terminal'))],
            'location_id' => ['required', 'integer', Rule::exists('locations', 'id')->where('type', 'store')],
            'machine_id' => ['nullable', 'string', 'max:50'],
            'serial_no' => ['nullable', 'string', 'max:50'],
            'ptu_number' => ['nullable', 'string', 'max:50'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['location_id.exists' => 'Choose a store location (warehouses have no registers).'];
    }
}
