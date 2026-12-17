<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// a closed shift waiting for, or sent to, the ERP (the outbox)
#[Fillable(['shift_id', 'status', 'attempts', 'next_attempt_at', 'http_status', 'erp_shift_id', 'message', 'sent_at', 'posted_at'])]
class ErpShiftUpload extends Model
{
    public const STATUSES = ['pending', 'sending', 'posted', 'failed'];

    protected function casts(): array
    {
        return ['attempts' => 'integer', 'http_status' => 'integer', 'erp_shift_id' => 'integer',
            'next_attempt_at' => 'datetime', 'sent_at' => 'datetime', 'posted_at' => 'datetime'];
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }
}
