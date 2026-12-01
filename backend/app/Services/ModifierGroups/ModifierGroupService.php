<?php

namespace App\Services\ModifierGroups;

use App\Exceptions\BusinessRuleException;
use App\Models\Modifier;
use App\Models\ModifierGroup;
use App\Support\ListSort;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

// Modifier groups and their options, saved together. Sale lines keep a snapshot of the options sold, so
// options can be renamed, repriced or removed without touching history.
class ModifierGroupService
{
    // the list's column-header sort keys
    public const SORTS = ['name', 'active', 'created_at'];

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->query($filters)->paginate(min((int) ($filters['per_page'] ?? 20), 100));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<ModifierGroup>
     */
    public function query(array $filters): Builder
    {
        $query = ModifierGroup::query()
            ->with('modifiers')
            ->withCount('products')
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where('name', 'like', "%{$search}%"))
            ->when(isset($filters['active']), fn ($q) => $q->where('active', $filters['active']))
            ->orderBy('name');

        return ListSort::apply($query, $filters, array_combine(self::SORTS, self::SORTS));
    }

    public function load(ModifierGroup $group): ModifierGroup
    {
        return $group->load('modifiers')->loadCount('products');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): ModifierGroup
    {
        return DB::transaction(function () use ($data) {
            $this->checkLimits($data);
            $group = ModifierGroup::create($data);
            $this->syncModifiers($group, $data['modifiers']);

            return $this->load($group->refresh());
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ModifierGroup $group, array $data): ModifierGroup
    {
        return DB::transaction(function () use ($group, $data) {
            $this->checkLimits($data);
            $group->update($data);
            $this->syncModifiers($group, $data['modifiers']);

            return $this->load($group);
        });
    }

    public function delete(ModifierGroup $group): void
    {
        $group->delete();   // products lose the group (pivot cascades); past sales keep their snapshot
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function checkLimits(array $data): void
    {
        if ($data['max_select'] > 0 && $data['min_select'] > $data['max_select']) {
            throw new BusinessRuleException('"At least" can\'t be more than "at most".');
        }
        $active = collect($data['modifiers'])->filter(fn ($m) => $m['active'] ?? true)->count();
        if ($data['min_select'] > $active) {
            throw new BusinessRuleException("Customers must pick {$data['min_select']}, but only {$active} options are active.");
        }
    }

    /**
     * @param  array<int, array{id?:int|null, name:string, price:int, active?:bool}>  $rows
     */
    private function syncModifiers(ModifierGroup $group, array $rows): void
    {
        $keep = [];
        foreach (array_values($rows) as $i => $row) {
            $attrs = ['name' => $row['name'], 'price' => $row['price'], 'active' => $row['active'] ?? true, 'sort' => $i];
            $existing = ! empty($row['id']) ? Modifier::where('modifier_group_id', $group->id)->find($row['id']) : null;
            if ($existing) {
                $existing->update($attrs);
                $keep[] = $existing->id;
            } else {
                $keep[] = $group->modifiers()->create($attrs)->id;
            }
        }
        Modifier::where('modifier_group_id', $group->id)->whereNotIn('id', $keep)->delete();
    }
}
