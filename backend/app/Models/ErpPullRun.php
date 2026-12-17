<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// one pull of master data and stock from the ERP
#[Fillable(['status', 'counts', 'message', 'user_id', 'started_at', 'finished_at'])]
class ErpPullRun extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['counts' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
