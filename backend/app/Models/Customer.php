<?php

namespace App\Models;

use App\Models\Concerns\AuditsActivity;
use App\Models\Concerns\HasAttachments;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

// A known buyer: loyalty points (changed only by SaleService), TIN for invoices, senior / PWD ID on file.
#[Fillable(['code', 'name', 'phone', 'email', 'address', 'tin', 'sc_pwd_type', 'sc_pwd_id', 'notes', 'active', 'erp_synced'])]
class Customer extends Model
{
    use AuditsActivity, HasAttachments;

    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['active' => 'boolean', 'points' => 'integer', 'erp_synced' => 'boolean'];
    }

    public const SC_PWD_TYPES = ['senior', 'pwd'];

    /** @return HasMany<Sale, $this> */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    // Approval hooks (optional): called by ApprovalService when this record's request is decided
    // public function onApprovalApproved(\App\Models\ApprovalRequest $request): void {}
    // public function onApprovalRejected(\App\Models\ApprovalRequest $request): void {}

    // the Audit Trail's module
    protected function auditLogName(): string
    {
        return 'Customers';
    }
}
