<?php

namespace App\Services\Terminals;

use App\Exceptions\BusinessRuleException;
use App\Models\Sale;
use App\Models\Terminal;
use App\Support\ListSort;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

// Terminals (tills). Their invoice counters and accumulated totals belong to SaleService.
class TerminalService
{
    // the list's column-header sort keys
    public const SORTS = ['code', 'name', 'active', 'created_at'];

    // fixed once the terminal has sales (they print on its invoices)
    private const FROZEN = ['code' => 'code', 'location_id' => 'store', 'machine_id' => 'MIN', 'serial_no' => 'serial number', 'ptu_no' => 'PTU number'];

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->query($filters)->paginate(min((int) ($filters['per_page'] ?? 20), 100));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Terminal>
     */
    public function query(array $filters): Builder
    {
        $query = Terminal::query()
            ->with('location:id,code,name')
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where(
                fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%")->orWhere('machine_id', 'like', "%{$search}%"),
            ))
            ->when($filters['location_id'] ?? null, fn ($q, $id) => $q->where('location_id', $id))
            ->when(isset($filters['active']), fn ($q) => $q->where('active', $filters['active']))
            ->orderBy('code');

        return ListSort::apply($query, $filters, array_combine(self::SORTS, self::SORTS));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Terminal
    {
        return DB::transaction(fn () => Terminal::create($data)->refresh()->load('location:id,code,name'));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Terminal $terminal, array $data): Terminal
    {
        return DB::transaction(function () use ($terminal, $data) {
            // invoices print these from the terminal: once it has sales they are part of its history
            if ($terminal->sales()->exists()) {
                foreach (self::FROZEN as $field => $label) {
                    if (array_key_exists($field, $data) && (string) $data[$field] !== (string) $terminal->{$field}) {
                        throw new BusinessRuleException("This terminal has sales: its {$label} can’t change. Add a new terminal instead.");
                    }
                }
            }
            $terminal->update($data);

            return $terminal->load('location:id,code,name');
        });
    }

    public function delete(Terminal $terminal): void
    {
        if (Sale::where('terminal_id', $terminal->id)->exists()) {
            throw new BusinessRuleException('This terminal has sales: deactivate it instead of deleting it.');
        }

        $terminal->delete();
    }
}
