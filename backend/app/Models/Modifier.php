<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// One option of a modifier group; price (centavos, may be 0) is added to the line's unit price.
#[Fillable(['modifier_group_id', 'name', 'price', 'sort', 'active'])]
class Modifier extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['price' => 'integer', 'sort' => 'integer', 'active' => 'boolean'];
    }

    /** @return BelongsTo<ModifierGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(ModifierGroup::class, 'modifier_group_id');
    }
}
