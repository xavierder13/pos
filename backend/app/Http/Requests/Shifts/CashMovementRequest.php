<?php

namespace App\Http\Requests\Shifts;

use App\Models\CashMovement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// POST /shifts/{shift}/cash: a pay-in or pay-out (centavos), or a no-sale drawer opening, with a reason.
class CashMovementRequest extends FormRequest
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
            'type' => ['required', Rule::in(CashMovement::TYPES)],
            'amount' => ['exclude_if:type,no_sale', 'required', 'integer', 'min:1', 'max:99999999999'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
