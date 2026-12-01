<?php

namespace App\Http\Controllers\API\ModifierGroups;

use App\Http\Controllers\Controller;
use App\Http\Requests\ModifierGroups\StoreModifierGroupRequest;
use App\Http\Requests\ModifierGroups\UpdateModifierGroupRequest;
use App\Http\Resources\ModifierGroups\ModifierGroupResource;
use App\Models\ModifierGroup;
use App\Services\ModifierGroups\ModifierGroupService;
use App\Support\ListSort;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// Thin controller: validate (Form Request) → Service → Resource.
class ModifierGroupController extends Controller
{
    public function __construct(private readonly ModifierGroupService $modifierGroups) {}

    // GET /modifier-groups?search=&active=1|0&per_page=&page=&sort=&order=
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'active' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ] + ListSort::rules(ModifierGroupService::SORTS));

        return ModifierGroupResource::collection($this->modifierGroups->paginate($filters));
    }

    public function show(ModifierGroup $modifierGroup): ModifierGroupResource
    {
        return new ModifierGroupResource($this->modifierGroups->load($modifierGroup));
    }

    public function store(StoreModifierGroupRequest $request): JsonResponse
    {
        return (new ModifierGroupResource($this->modifierGroups->create($request->validated())))->response()->setStatusCode(201);
    }

    public function update(UpdateModifierGroupRequest $request, ModifierGroup $modifierGroup): ModifierGroupResource
    {
        return new ModifierGroupResource($this->modifierGroups->update($modifierGroup, $request->validated()));
    }

    public function destroy(ModifierGroup $modifierGroup): JsonResponse
    {
        $this->modifierGroups->delete($modifierGroup);

        return response()->json(['message' => 'Modifier Group deleted.']);
    }
}
