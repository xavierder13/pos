<?php

namespace App\Http\Requests\Shifts;

use App\Models\Shift;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// POST /shifts/{shift}/close: the counted cash (centavos), or the count by bill and coin, and notes.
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
            'counted_cash' => ['required_without:cash_count', 'nullable', 'integer', 'min:0', 'max:99999999999'],
            // the drawer by bill and coin: [{ value (centavos, one of Shift::DENOMINATIONS), pieces }]; its total is the count
            'cash_count' => ['nullable', 'array', 'max:'.count(Shift::DENOMINATIONS)],
            'cash_count.*.value' => ['required', 'integer', 'distinct', Rule::in(Shift::DENOMINATIONS)],
            'cash_count.*.pieces' => ['required', 'integer', 'min:0', 'max:100000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
