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
use Illuminate\Database\Eloquent\Relations\HasOne;

// A register (till) at a store location. Its sequences (invoice, return, Z) and grand total are
// changed only by SaleService / ShiftService under lockForUpdate, never through the form.
#[Fillable(['code', 'name', 'location_id', 'machine_id', 'serial_no', 'ptu_number', 'active'])]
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
        return ['active' => 'boolean', 'grand_total' => 'integer', 'next_invoice_no' => 'integer', 'next_return_no' => 'integer', 'next_z_no' => 'integer'];
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** @return HasMany<Shift, $this> */
    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class);
    }

    /** @return HasOne<Shift, $this> */
    public function openShift(): HasOne
    {
        return $this->hasOne(Shift::class)->where('status', 'open');
    }

    // Approval hooks (optional): called by ApprovalService when this record's request is decided
    // public function onApprovalApproved(\App\Models\ApprovalRequest $request): void {}
    // public function onApprovalRejected(\App\Models\ApprovalRequest $request): void {}

    // the Audit Trail's module
    protected function auditLogName(): string
    {
        return 'Terminals';
    }
}
