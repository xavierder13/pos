<?php

namespace App\Models;

use App\Models\Concerns\AuditsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

// The one row of store-wide settings (business on the invoice, tax mode, discounts, loyalty).
// StoreSetting::current() always returns it (created with defaults if missing).
#[Fillable(['business_name', 'trade_name', 'address', 'tin', 'branch_code', 'vat_registered', 'vat_rate_bp',
    'sc_pwd_discount_bp', 'max_discount_bp', 'blind_close', 'loyalty_enabled', 'points_earn_per', 'point_value',
    'receipt_header', 'receipt_footer', 'ewallet_qr', 'ewallet_qr_label'])]
class StoreSetting extends Model
{
    use AuditsActivity;

    // the QR image is big: the audit trail leaves it out, the other fields are logged as usual
    protected array $auditIgnore = ['ewallet_qr'];

    protected function casts(): array
    {
        return [
            'vat_registered' => 'boolean',
            'vat_rate_bp' => 'integer',
            'sc_pwd_discount_bp' => 'integer',
            'max_discount_bp' => 'integer',
            'loyalty_enabled' => 'boolean',
            'blind_close' => 'boolean',
            'points_earn_per' => 'integer',
            'point_value' => 'integer',
        ];
    }

    public static function current(): self
    {
        return self::query()->orderBy('id')->first() ?? self::create([]);
    }

    protected function auditLogName(): string
    {
        return 'Settings';
    }
}
