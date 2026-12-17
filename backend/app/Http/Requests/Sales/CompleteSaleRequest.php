<?php

namespace App\Http\Requests\Sales;

use App\Models\Sale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// POST /sales: the register's ticket. Prices are NOT sent: the server prices every line from the
// catalog. Quantities ≤ 3 decimals; payment amounts integer centavos (cash = what was handed over).
class CompleteSaleRequest extends FormRequest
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
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'discount_pct' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
            'statutory' => ['nullable', 'array'],
            'statutory.type' => ['required_with:statutory', Rule::in(Sale::STATUTORY_TYPES)],
            'statutory.id_no' => ['required_with:statutory', 'string', 'max:50'],
            'statutory.name' => ['required_with:statutory', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1', 'max:300'],
            'lines.*.product_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:99999'],
            'lines.*.unit_id' => ['nullable', 'integer'],   // a selling unit of the product (pack, box); none = the base unit
            'lines.*.modifier_ids' => ['sometimes', 'array', 'max:50'],
            'lines.*.modifier_ids.*' => ['integer'],
            'lines.*.serials' => ['sometimes', 'array', 'max:1000'],   // serial-tracked products: one per unit
            'lines.*.serials.*' => ['string', 'max:100'],
            'payments' => ['required', 'array', 'min:1', 'max:10'],
            'payments.*.method' => ['required', Rule::in(Sale::METHODS)],
            'payments.*.amount' => ['required', 'integer', 'min:1', 'max:99999999999'],
            // e-wallet: which wallet, and its reference number (for reconciling with the wallet's statement)
            'payments.*.provider' => ['nullable', 'required_if:payments.*.method,ewallet', Rule::in(Sale::EWALLET_PROVIDERS)],
            'payments.*.reference' => ['nullable', 'required_if:payments.*.method,ewallet', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
            'held_sale_id' => ['nullable', 'ulid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lines.required' => 'The sale has no items.',
            'payments.required' => 'Take a payment first.',
            'statutory.id_no.required_with' => 'Enter the senior / PWD ID number.',
            'statutory.name.required_with' => 'Enter the name on the ID.',
            'payments.*.reference.required_if' => 'Enter the e-wallet reference number.',
            'payments.*.provider.required_if' => 'Choose the e-wallet (GCash, Maya, QR Ph…).',
        ];
    }
}
