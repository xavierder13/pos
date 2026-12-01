<?php

namespace App\Http\Requests\Sales;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// POST /sales — a sale from the register. Amounts are integer centavos; the server recomputes the
// sale from current prices and refuses it (422) when its total differs from expected_total.
class CompleteSaleRequest extends FormRequest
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
            'client_id' => ['required', 'ulid'],
            'terminal_id' => ['required', 'integer', 'exists:terminals,id'],
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.product_id' => ['required', 'integer', 'distinct'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999', 'decimal:0,3'],
            'discount_pct' => ['nullable', 'numeric', 'min:0', 'max:99.99', 'decimal:0,2'],   // a sale always has something to pay
            'statutory' => ['nullable', 'array'],
            'statutory.type' => ['required_with:statutory', Rule::in(array_keys(config('pos.statutory_discounts')))],
            'statutory.name' => ['required_with:statutory', 'string', 'max:120'],
            'statutory.id_no' => ['required_with:statutory', 'string', 'max:50'],
            'statutory.tin' => ['nullable', 'string', 'max:30'],
            'payments' => ['required', 'array', 'min:1', 'max:10'],
            'payments.*.method' => ['required', Rule::in(config('pos.payment_methods'))],
            'payments.*.amount' => ['required', 'integer', 'min:1', 'max:100000000000'],
            'payments.*.reference' => ['nullable', 'string', 'max:100'],
            'expected_total' => ['required', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lines.*.product_id.distinct' => 'A product appears twice: put it on one line with its quantity.',
            'statutory.name.required_with' => 'Enter the senior citizen / PWD’s name.',
            'statutory.id_no.required_with' => 'Enter the senior citizen / PWD ID number.',
        ];
    }
}
