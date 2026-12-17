<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// A completed sale or a return (type). Written once by SaleService; never edited. A void only sets
// status / voided_* (amounts stay, the number is never reused). Money: integer centavos, positive
// for returns too (reports subtract them).
#[Fillable(['id', 'number', 'type', 'original_sale_id', 'terminal_id', 'location_id', 'shift_id', 'user_id', 'approved_by', 'customer_id',
    'status', 'vat_registered', 'issuer', 'discount_pct', 'statutory_type', 'statutory_id_no', 'statutory_name',
    'subtotal', 'discount_amount', 'statutory_discount', 'vat_exemption', 'vatable_sales', 'vat_amount',
    'exempt_sales', 'zero_rated_sales', 'total', 'paid_amount', 'change_amount', 'points_earned', 'points_redeemed',
    'reason', 'note', 'stock_document_id', 'completed_at', 'voided_at', 'voided_by', 'void_reason'])]
class Sale extends Model
{
    use HasUlids;

    public const STATUTORY_TYPES = ['senior', 'pwd'];

    public const METHODS = ['cash', 'card', 'ewallet', 'points'];

    public const EWALLET_PROVIDERS = ['gcash', 'maya', 'qrph', 'other'];

    protected function casts(): array
    {
        return [
            'vat_registered' => 'boolean',
            'issuer' => 'array',
            'discount_pct' => 'decimal:2',
            'subtotal' => 'integer',
            'discount_amount' => 'integer',
            'statutory_discount' => 'integer',
            'vat_exemption' => 'integer',
            'vatable_sales' => 'integer',
            'vat_amount' => 'integer',
            'exempt_sales' => 'integer',
            'zero_rated_sales' => 'integer',
            'total' => 'integer',
            'paid_amount' => 'integer',
            'change_amount' => 'integer',
            'points_earned' => 'integer',
            'points_redeemed' => 'integer',
            'completed_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function isReturn(): bool
    {
        return $this->type === 'return';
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
    public function returns(): HasMany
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

    /** @return BelongsTo<Shift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
