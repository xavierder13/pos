<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

// Rates are basis points (1200 = 12 %); money (points_earn_per, point_value) integer centavos.
class StoreSettingRequest extends FormRequest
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
            'business_name' => ['required', 'string', 'max:255'],
            'trade_name' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'tin' => ['nullable', 'string', 'max:30'],
            'branch_code' => ['required', 'string', 'max:10'],
            'vat_registered' => ['required', 'boolean'],
            'vat_rate_bp' => ['required', 'integer', 'min:0', 'max:5000'],
            'sc_pwd_discount_bp' => ['required', 'integer', 'min:0', 'max:10000'],
            'max_discount_bp' => ['required', 'integer', 'min:0', 'max:10000'],
            'blind_close' => ['sometimes', 'boolean'],
            'loyalty_enabled' => ['required', 'boolean'],
            'points_earn_per' => ['required', 'integer', 'min:1', 'max:100000000'],
            'point_value' => ['required', 'integer', 'min:1', 'max:100000000'],
            'receipt_header' => ['nullable', 'string', 'max:500'],
            'receipt_footer' => ['nullable', 'string', 'max:500'],
            // the merchant QR as a data URL (PNG / JPEG / WebP, about 500 KB at most)
            'ewallet_qr' => ['nullable', 'string', 'max:700000', 'regex:/^data:image\/(png|jpeg|webp);base64,[A-Za-z0-9+\/=]+$/'],
            'ewallet_qr_label' => ['nullable', 'string', 'max:100'],
        ];
    }
}
