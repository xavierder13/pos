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

    /**
     * The BIR header an invoice or reading of this location is issued under: the business's name and TIN, with the
     * branch's own code and address (each branch is registered with its RDO); the store-wide values where the location
     * has none.
     *
     * @return array{business_name: ?string, trade_name: ?string, address: ?string, tin: ?string, branch_code: ?string}
     */
    public function issuerFor(?Location $location): array
    {
        return [
            'business_name' => $this->business_name,
            'trade_name' => $this->trade_name,
            'address' => $location?->address ?: $this->address,
            'tin' => $this->tin,
            'branch_code' => $location?->bir_branch_code ?: $this->branch_code,
        ];
    }

    protected function auditLogName(): string
    {
        return 'Settings';
    }
}
