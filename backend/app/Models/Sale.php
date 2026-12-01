<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// A completed sale or a refund (type). Written once by SaleService and never updated (pos-domain
// invariant 2): a refund is another Sale with type `refund` and original_sale_id. Money in centavos.
#[Fillable(['client_id', 'type', 'number', 'terminal_id', 'location_id', 'user_id', 'original_sale_id', 'status',
    'vat_rate_bp', 'discount_pct', 'subtotal', 'discount_amount', 'sc_pwd_discount_amount', 'vat_exempt_amount', 'total',
    'vatable_sales', 'vat_amount', 'vat_exempt_sales', 'zero_rated_sales', 'paid_amount', 'change_amount',
    'statutory_type', 'statutory_name', 'statutory_id_no', 'statutory_tin', 'reason', 'restocked', 'note', 'completed_at'])]
class Sale extends Model
{
    public const TYPES = ['sale', 'refund'];

    // printed number prefix per type
    public const PREFIXES = ['sale' => 'SI', 'refund' => 'RF'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'vat_rate_bp' => 'integer',
            'discount_pct' => 'decimal:2',
            'subtotal' => 'integer',
            'discount_amount' => 'integer',
            'sc_pwd_discount_amount' => 'integer',
            'vat_exempt_amount' => 'integer',
            'total' => 'integer',
            'vatable_sales' => 'integer',
            'vat_amount' => 'integer',
            'vat_exempt_sales' => 'integer',
            'zero_rated_sales' => 'integer',
            'paid_amount' => 'integer',
            'change_amount' => 'integer',
            'restocked' => 'boolean',
            'completed_at' => 'datetime',
        ];
    }

    /** SI-000000124 */
    public function displayNumber(): string
    {
        return self::PREFIXES[$this->type].'-'.str_pad((string) $this->number, 9, '0', STR_PAD_LEFT);
    }

    /** @return HasMany<SaleLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(SaleLine::class);
    }

    /** @return HasMany<SalePayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class);
    }

    /** @return HasMany<Sale, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Sale::class, 'original_sale_id');
    }

    /** @return BelongsTo<Sale, $this> */
    public function original(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'original_sale_id');
    }

    /** @return BelongsTo<Terminal, $this> */
    public function terminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
