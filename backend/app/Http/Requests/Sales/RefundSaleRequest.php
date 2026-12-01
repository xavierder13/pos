<?php

namespace App\Http\Requests\Sales;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// POST /sales/{sale}/refunds — give back part or all of what is left of a sale.
class RefundSaleRequest extends FormRequest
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
            'reason' => ['required', 'string', 'max:255'],
            'restock' => ['sometimes', 'boolean'],
            'method' => ['required', Rule::in(config('pos.payment_methods'))],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.sale_line_id' => ['required', 'integer', 'distinct'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0', 'max:99999', 'decimal:0,3'],
        ];
    }
}
