<?php

namespace App\Models;

use App\Exceptions\BusinessRuleException;
use App\Models\Concerns\AuditsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

// The one ERP connection. ErpSetting::current() always returns it. The secret is encrypted and never sent back.
#[Fillable(['enabled', 'base_url', 'client_id', 'client_secret', 'cursors', 'last_pull_at'])]
#[Hidden(['client_secret'])]
class ErpSetting extends Model
{
    use AuditsActivity;

    protected array $auditIgnore = ['client_secret', 'cursors', 'last_pull_at'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'client_secret' => 'encrypted', 'cursors' => 'array', 'last_pull_at' => 'datetime'];
    }

    public static function current(): self
    {
        return self::query()->orderBy('id')->first() ?? self::create([]);
    }

    public static function connected(): bool
    {
        $s = self::current();

        return $s->enabled && $s->base_url && $s->client_id && $s->client_secret;
    }

    /**
     * While connected the ERP owns purchasing and stock: the POS's own stock documents are refused. Lines that are all
     * lot / serial products are let through ($productIds given): the ERP's stock list has no lots, so those products keep
     * their stock here (receipts with lot numbers and expiry, which the till needs for FEFO and serial scans).
     *
     * @param  array<int, int|string>|null  $productIds
     */
    public static function guardLocalStock(string $what, ?array $productIds = null): void
    {
        if (! self::connected()) {
            return;
        }
        if ($productIds && ! Product::whereIn('id', $productIds)->where(fn ($q) => $q->whereNull('tracking')->orWhere('tracking', 'none'))->exists()) {
            return;
        }
        throw new BusinessRuleException("{$what} is done in the ERP while the POS is connected to it. Stock here is refreshed from the ERP"
            .($productIds !== null ? ' (only lot / serial products are received, adjusted or moved here).' : '.'));
    }

    protected function auditLogName(): string
    {
        return 'Settings';
    }
}
