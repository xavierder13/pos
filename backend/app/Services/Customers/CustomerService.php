<?php

namespace App\Services\Customers;

use App\Exceptions\BusinessRuleException;
use App\Models\Customer;
use App\Models\Sale;
use App\Support\ListSort;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

// Customers. The register searches them by name / phone / code; a customer with sales is kept.
class CustomerService
{
    // the list's column-header sort keys
    public const SORTS = ['code', 'name', 'points', 'active', 'created_at'];

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->query($filters)->paginate(min((int) ($filters['per_page'] ?? 20), 100));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Customer>
     */
    public function query(array $filters): Builder
    {
        $query = Customer::query()
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where(
                fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"),
            ))
            ->when(isset($filters['active']), fn ($q) => $q->where('active', $filters['active']))
            ->orderBy('name');

        return ListSort::apply($query, $filters, array_combine(self::SORTS, self::SORTS));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Customer
    {
        return DB::transaction(function () use ($data) {
            $customer = Customer::create(['code' => $data['code'] ?? 'TMP-'.bin2hex(random_bytes(6))] + $data);
            if (empty($data['code'])) {
                $customer->update(['code' => 'CUS-'.str_pad((string) $customer->id, 6, '0', STR_PAD_LEFT)]);
            }

            return $customer->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Customer $customer, array $data): Customer
    {
        return DB::transaction(function () use ($customer, $data) {
            if (array_key_exists('code', $data) && empty($data['code'])) {
                unset($data['code']);   // keep the code it has
            }
            $customer->update($data);

            return $customer;
        });
    }

    public function delete(Customer $customer): void
    {
        if (Sale::where('customer_id', $customer->id)->exists()) {
            throw new BusinessRuleException('This customer has sales: deactivate them instead of deleting.');
        }
        $customer->delete();
    }
}
