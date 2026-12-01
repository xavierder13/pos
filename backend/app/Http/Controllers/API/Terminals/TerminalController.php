<?php

namespace App\Http\Controllers\API\Terminals;

use App\Http\Controllers\Controller;
use App\Http\Requests\Terminals\StoreTerminalRequest;
use App\Http\Requests\Terminals\UpdateTerminalRequest;
use App\Http\Resources\Terminals\TerminalResource;
use App\Models\Terminal;
use App\Services\Terminals\TerminalService;
use App\Support\ListSort;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// Thin controller: validate (Form Request) → Service → Resource.
class TerminalController extends Controller
{
    public function __construct(private readonly TerminalService $terminals) {}

    // GET /terminals?search=&location_id=&active=1|0&per_page=&page=&sort=&order=
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'location_id' => ['nullable', 'integer'],
            'active' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ] + ListSort::rules(TerminalService::SORTS));

        return TerminalResource::collection($this->terminals->paginate($filters));
    }

    public function show(Terminal $terminal): TerminalResource
    {
        return new TerminalResource($terminal->load('location:id,code,name'));
    }

    public function store(StoreTerminalRequest $request): JsonResponse
    {
        return (new TerminalResource($this->terminals->create($request->validated())))->response()->setStatusCode(201);
    }

    public function update(UpdateTerminalRequest $request, Terminal $terminal): TerminalResource
    {
        return new TerminalResource($this->terminals->update($terminal, $request->validated()));
    }

    public function destroy(Terminal $terminal): JsonResponse
    {
        $this->terminals->delete($terminal);

        return response()->json(['message' => 'Terminal deleted.']);
    }
}
