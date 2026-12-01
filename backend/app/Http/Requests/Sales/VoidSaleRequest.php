<?php

namespace App\Http\Requests\Sales;

use Illuminate\Foundation\Http\FormRequest;

// POST /sales/{sale}/void: a reason is required (kept on the sale and in the activity log).
class VoidSaleRequest extends FormRequest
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
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
