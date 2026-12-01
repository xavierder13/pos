<?php

namespace App\Http\Requests\Sales;

use Illuminate\Foundation\Http\FormRequest;

// POST /sales/{sale}/returns: which sold lines come back, how many, whether they go back on the shelf.
class SaleReturnRequest extends FormRequest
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
            'id' => ['required', 'ulid'],
            'override_pin' => ['nullable', 'digits_between:4,8'],   // a manager's POS PIN (ManagerOverride)
            'terminal_id' => ['required', 'integer', 'exists:terminals,id'],
            'reason' => ['required', 'string', 'max:255'],
            'refund_method' => ['required', 'in:cash,card,ewallet'],
            'reference' => ['nullable', 'string', 'max:100'],
            'lines' => ['required', 'array', 'min:1', 'max:300'],
            'lines.*.sale_line_id' => ['required', 'integer', 'distinct'],
            'lines.*.quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0'],
            'lines.*.restock' => ['sometimes', 'boolean'],
            'lines.*.serials' => ['sometimes', 'array'],   // serial lines: which units come back
            'lines.*.serials.*' => ['string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['lines.required' => 'Choose what is being returned.'];
    }
}
