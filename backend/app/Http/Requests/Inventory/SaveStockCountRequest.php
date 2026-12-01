<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;

// PUT /inventory/counts/{count}: typed counts (null clears a line).
class SaveStockCountRequest extends FormRequest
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
            'note' => ['nullable', 'string', 'max:1000'],
            'lines' => ['present', 'array', 'max:5000'],
            'lines.*.line_id' => ['required', 'integer'],
            'lines.*.counted_quantity' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:999999'],
        ];
    }
}
