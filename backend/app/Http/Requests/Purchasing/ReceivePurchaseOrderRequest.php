<?php

namespace App\Http\Requests\Purchasing;

use Illuminate\Foundation\Http\FormRequest;

// POST /purchase-orders/{po}/receive: quantities per PO line (≤ 3 decimals), optional actual unit cost (centavos).
class ReceivePurchaseOrderRequest extends FormRequest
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
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:300'],
            'lines.*.line_id' => ['required', 'integer', 'distinct'],
            'lines.*.quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999'],
            'lines.*.unit_cost' => ['nullable', 'integer', 'min:0', 'max:99999999999'],
            'lines.*.lot_no' => ['nullable', 'string', 'max:50'],          // batch-tracked products
            'lines.*.expiry_date' => ['nullable', 'date_format:Y-m-d'],
            'lines.*.serials' => ['nullable', 'array', 'max:1000'],        // serial-tracked products
            'lines.*.serials.*' => ['string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['lines.required' => 'Enter what was delivered.'];
    }
}
