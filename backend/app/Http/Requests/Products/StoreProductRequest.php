<?php

namespace App\Http\Requests\Products;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// create (POST) and update (PUT) share the rules
class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // the route's `permission:` middleware decides
    }

    /**
     * @return array<string, mixed>
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'sku' => is_string($this->sku) ? strtoupper(trim($this->sku)) : $this->sku,
            'barcode' => is_string($this->barcode) && trim($this->barcode) !== '' ? trim($this->barcode) : null,
            ...(is_array($this->units) ? ['units' => array_map(fn ($u) => is_array($u)
                ? ['barcode' => is_string($u['barcode'] ?? null) && trim($u['barcode']) !== '' ? trim($u['barcode']) : null] + $u : $u, $this->units)] : []),
            'reorder_level' => $this->reorder_level ?? 0,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'sku' => ['required', 'string', 'max:64', Rule::unique('products', 'sku')->ignore($this->route('product'))],
            'barcode' => ['nullable', 'string', 'max:64', Rule::unique('products', 'barcode')->ignore($this->route('product')),
                Rule::unique('product_units', 'barcode')->where(fn ($q) => $q->where('product_id', '!=', $this->route('product')?->id ?? 0))],
            // selling units besides the base one (G2): [{ id?, name, factor (base units in one), barcode?, price? (centavos; null =
            // factor × price), active? }]; sent = the full list (missing ones are removed); stock-tracked lots / serials can't have any
            'units' => ['sometimes', 'array', 'max:10'],
            'units.*.id' => ['nullable', 'integer'],
            'units.*.name' => ['required', 'string', 'max:40', 'distinct:ignore_case'],
            'units.*.factor' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:99999'],
            'units.*.barcode' => ['nullable', 'string', 'max:64', 'distinct', 'different:barcode', Rule::unique('products', 'barcode'),
                Rule::unique('product_units', 'barcode')->where(fn ($q) => $q->where('product_id', '!=', $this->route('product')?->id ?? 0))],
            'units.*.price' => ['nullable', 'integer', 'min:0', 'max:99999999999'],
            'units.*.active' => ['sometimes', 'boolean'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            // a variant of another product (one level: the parent can't itself be a variant)
            'parent_id' => ['nullable', 'integer', Rule::exists('products', 'id')->whereNull('parent_id'), Rule::notIn([$this->route('product')?->id])],
            'variant_name' => ['nullable', 'required_with:parent_id', 'string', 'max:100'],
            'modifier_group_ids' => ['sometimes', 'array', 'max:20'],
            'modifier_group_ids.*' => ['integer', 'distinct', 'exists:modifier_groups,id'],
            'unit' => ['required', Rule::in(Product::UNITS)],
            // money: integer centavos
            'price' => ['required', 'integer', 'min:0', 'max:99999999999'],
            'cost' => ['nullable', 'integer', 'min:0', 'max:99999999999'],
            'tax_class' => ['required', Rule::in(Product::TAX_CLASSES)],
            'sc_pwd_eligible' => ['sometimes', 'boolean'],
            'track_stock' => ['sometimes', 'boolean'],
            'tracking' => ['sometimes', Rule::in(Product::TRACKING)],   // batch & expiry / serial numbers (stock-tracked only)
            'reorder_level' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'parent_id.exists' => 'Choose a main product (not a variant) as the parent.',
            'parent_id.not_in' => 'A product can\'t be its own variant.',
            'variant_name.required_with' => 'Name the variant, e.g. Large or Red.',
            'units.*.barcode.unique' => 'Another product or unit already has this barcode.',
            'units.*.barcode.different' => 'This is the product\'s own barcode (the base unit).',
            'units.*.name.distinct' => 'Two units have the same name.',
        ];
    }
}
