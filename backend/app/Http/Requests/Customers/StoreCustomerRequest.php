<?php

namespace App\Http\Requests\Customers;

use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// create (POST) and update (PUT) share the rules. code is optional (CUS-000001 when left blank);
// points are not a field: only sales and returns change them.
class StoreCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // the route's `permission:` middleware decides
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->code)) {
            $this->merge(['code' => strtoupper(trim($this->code)) ?: null]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => ['nullable', 'string', 'max:20', 'alpha_dash', Rule::unique('customers', 'code')->ignore($this->route('customer'))],
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'tin' => ['nullable', 'string', 'max:30'],
            'sc_pwd_type' => ['nullable', Rule::in(Customer::SC_PWD_TYPES)],
            'sc_pwd_id' => ['nullable', 'required_with:sc_pwd_type', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['sc_pwd_id.required_with' => 'Enter the senior / PWD ID number.'];
    }
}
