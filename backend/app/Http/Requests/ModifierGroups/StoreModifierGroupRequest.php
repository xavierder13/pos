<?php

namespace App\Http\Requests\ModifierGroups;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// create (POST) and update (PUT) share the rules. modifiers is the full list (ids keep existing ones,
// rows without an id are new, missing ones are removed). price: integer centavos.
class StoreModifierGroupRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255', Rule::unique('modifier_groups', 'name')->ignore($this->route('modifierGroup'))],
            'min_select' => ['required', 'integer', 'min:0', 'max:50'],
            'max_select' => ['required', 'integer', 'min:0', 'max:50'],
            'active' => ['sometimes', 'boolean'],
            'modifiers' => ['required', 'array', 'min:1', 'max:100'],
            'modifiers.*.id' => ['nullable', 'integer'],
            'modifiers.*.name' => ['required', 'string', 'max:255', 'distinct'],
            'modifiers.*.price' => ['required', 'integer', 'min:0', 'max:99999999999'],
            'modifiers.*.active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['modifiers.required' => 'Add at least one option.', 'modifiers.*.name.distinct' => 'Two options have the same name.'];
    }
}
