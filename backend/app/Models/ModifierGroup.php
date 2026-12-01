<?php

namespace App\Models;

use App\Models\Concerns\AuditsActivity;
use App\Models\Concerns\HasAttachments;
use Database\Factories\ModifierGroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

// A set of options for products (F&B add-ons, sizes, sugar level): pick between min_select and max_select
// (0 = no limit) of its modifiers. Attached to products; a sale line snapshots what was chosen.
#[Fillable(['name', 'min_select', 'max_select', 'active'])]
class ModifierGroup extends Model
{
    use AuditsActivity, HasAttachments;

    /** @use HasFactory<ModifierGroupFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['active' => 'boolean', 'min_select' => 'integer', 'max_select' => 'integer'];
    }

    /** @return HasMany<Modifier, $this> */
    public function modifiers(): HasMany
    {
        return $this->hasMany(Modifier::class)->orderBy('sort')->orderBy('id');
    }

    /** @return BelongsToMany<Product, $this> */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class);
    }

    // Approval hooks (optional): called by ApprovalService when this record's request is decided
    // public function onApprovalApproved(\App\Models\ApprovalRequest $request): void {}
    // public function onApprovalRejected(\App\Models\ApprovalRequest $request): void {}

    // the Audit Trail's module
    protected function auditLogName(): string
    {
        return 'Modifier Groups';
    }
}
