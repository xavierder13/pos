<?php

namespace App\Models;

use App\Models\Concerns\AuditsActivity;
use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// An order to a supplier. draft (editable) → ordered → partial → received; or cancelled (before any
// receiving). Receiving posts stock receipts through InventoryService.
#[Fillable(['number', 'supplier_id', 'location_id', 'status', 'expected_date', 'note', 'total', 'user_id', 'ordered_at'])]
class PurchaseOrder extends Model
{
    use AuditsActivity, HasAttachments;

    public const STATUSES = ['draft', 'ordered', 'partial', 'received', 'cancelled'];

    protected function casts(): array
    {
        return ['total' => 'integer', 'expected_date' => 'date:Y-m-d', 'ordered_at' => 'datetime'];
    }

    /** @return HasMany<PurchaseOrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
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

    /** @return HasMany<StockDocument, $this> */
    public function receipts(): HasMany
    {
        return $this->hasMany(StockDocument::class);
    }

    protected function auditLogName(): string
    {
        return 'Purchasing';
    }
}
