<?php

namespace App\Services\Terminals;

use App\Exceptions\BusinessRuleException;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\Terminal;
use App\Support\ListSort;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

// Registers. A terminal with sales or shifts is kept for the journal: deactivate it instead.
class TerminalService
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
     * @return Builder<Terminal>
     */
    public function query(array $filters): Builder
    {
        $query = Terminal::query()
            ->with(['location:id,code,name', 'openShift.user:id,name'])
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where(
                fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"),
            ))
            ->when($filters['location_id'] ?? null, fn ($q, $id) => $q->where('location_id', $id))
            ->when(isset($filters['active']), fn ($q) => $q->where('active', $filters['active']))
            ->orderBy('code');

        return ListSort::apply($query, $filters, array_combine(self::SORTS, self::SORTS));
    }

    public function load(Terminal $terminal): Terminal
    {
        return $terminal->load(['location:id,code,name', 'openShift.user:id,name']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Terminal
    {
        return DB::transaction(fn () => $this->load(Terminal::create($data)->refresh()));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Terminal $terminal, array $data): Terminal
    {
        return DB::transaction(function () use ($terminal, $data) {
            if (isset($data['location_id']) && (int) $data['location_id'] !== $terminal->location_id && $terminal->openShift()->exists()) {
                throw new BusinessRuleException('Close the open shift before moving the terminal to another store.');
            }
            $terminal->update($data);

            return $this->load($terminal);
        });
    }

    public function delete(Terminal $terminal): void
    {
        if (Sale::where('terminal_id', $terminal->id)->exists() || Shift::where('terminal_id', $terminal->id)->exists()) {
            throw new BusinessRuleException('This terminal has shifts or sales: deactivate it instead of deleting it.');
        }
        $terminal->delete();
    }
}
