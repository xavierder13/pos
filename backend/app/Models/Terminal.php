<?php

namespace App\Models;

use App\Models\Concerns\AuditsActivity;
use App\Models\Concerns\HasAttachments;
use Database\Factories\TerminalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// A till at a store location. The invoice / refund counters and the accumulated totals are not
// fillable: only SaleService moves them (locked, in the sale's transaction).
#[Fillable(['code', 'name', 'location_id', 'machine_id', 'serial_no', 'ptu_no', 'active'])]
class Terminal extends Model
{
    use AuditsActivity, HasAttachments;

    /** @use HasFactory<TerminalFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'last_invoice_no' => 'integer',
            'last_refund_no' => 'integer',
            'accumulated_sales' => 'integer',
            'accumulated_refunds' => 'integer',
        ];
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** @return HasMany<Sale, $this> */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    // the Audit Trail's module
    protected function auditLogName(): string
    {
        return 'Terminals';
    }
}
