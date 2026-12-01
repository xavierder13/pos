<?php

namespace App\Services\Suppliers;

use App\Exceptions\BusinessRuleException;
use App\Models\PurchaseOrder;
use App\Models\StockDocument;
use App\Models\Supplier;
use App\Support\ListSort;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

// Suppliers. One with purchase orders or receipts is kept: deactivate it instead.
class SupplierService
{
    // the list's column-header sort keys
    public const SORTS = ['code', 'name', 'active', 'created_at'];

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->query($filters)->paginate(min((int) ($filters['per_page'] ?? 20), 100));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Supplier>
     */
    public function query(array $filters): Builder
    {
        $query = Supplier::query()
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where(
                fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('contact_person', 'like', "%{$search}%"),
            ))
            ->when(isset($filters['active']), fn ($q) => $q->where('active', $filters['active']))
            ->orderBy('name');

        return ListSort::apply($query, $filters, array_combine(self::SORTS, self::SORTS));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Supplier
    {
        return DB::transaction(function () use ($data) {
            $data['payment_terms'] ??= 0;
            $supplier = Supplier::create(['code' => $data['code'] ?? 'TMP-'.bin2hex(random_bytes(6))] + $data);
            if (empty($data['code'])) {
                $supplier->update(['code' => 'SUP-'.str_pad((string) $supplier->id, 6, '0', STR_PAD_LEFT)]);
            }

            return $supplier->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Supplier $supplier, array $data): Supplier
    {
        return DB::transaction(function () use ($supplier, $data) {
            if (array_key_exists('code', $data) && empty($data['code'])) {
                unset($data['code']);
            }
            $data['payment_terms'] ??= $supplier->payment_terms;
            $supplier->update($data);

            return $supplier;
        });
    }

    public function delete(Supplier $supplier): void
    {
        if (PurchaseOrder::where('supplier_id', $supplier->id)->exists() || StockDocument::where('supplier_id', $supplier->id)->exists()) {
            throw new BusinessRuleException('This supplier has orders or receipts: deactivate it instead of deleting it.');
        }
        $supplier->delete();
    }
}
