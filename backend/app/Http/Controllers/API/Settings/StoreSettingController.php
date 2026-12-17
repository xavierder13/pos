<?php

namespace App\Http\Controllers\API\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StoreSettingRequest;
use App\Models\ErpSetting;
use App\Models\StoreSetting;
use Illuminate\Http\JsonResponse;

// GET /store-settings (every signed-in user: the register and receipts need them; nothing secret)
// PUT /store-settings (store-setting-edit)
class StoreSettingController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json(['data' => self::shape(StoreSetting::current())]);
    }

    public function update(StoreSettingRequest $request): JsonResponse
    {
        $settings = StoreSetting::current();
        $settings->update($request->validated());

        return response()->json(['data' => self::shape($settings), 'message' => 'Store settings saved.']);
    }

    /**
     * @return array<string, mixed>
     */
    public static function shape(StoreSetting $s): array
    {
        return $s->only(['business_name', 'trade_name', 'address', 'tin', 'branch_code', 'vat_registered', 'vat_rate_bp',
            'sc_pwd_discount_bp', 'max_discount_bp', 'blind_close', 'loyalty_enabled', 'points_earn_per', 'point_value',
            'receipt_header', 'receipt_footer', 'ewallet_qr', 'ewallet_qr_label']) + ['updated_at' => $s->updated_at?->toIso8601String()] + ['erp_connected' => ErpSetting::connected()];
    }
}
