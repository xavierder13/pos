<?php

namespace App\Http\Controllers\API\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Requests\Shifts\CashMovementRequest;
use App\Http\Requests\Shifts\CloseShiftRequest;
use App\Http\Requests\Shifts\OpenShiftRequest;
use App\Http\Resources\Shifts\ShiftResource;
use App\Models\Shift;
use App\Models\StoreSetting;
use App\Services\Erp\ErpSyncService;
use App\Services\Shifts\ShiftService;
use App\Support\ListSort;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// Shifts: the register opens / closes them and records pay-ins / pay-outs (shift-use); the back
// office lists them and reads X / Z reports (shift-list). Money is integer centavos.
class ShiftController extends Controller
{
    public function __construct(private readonly ShiftService $shifts) {}

    // GET /shifts?terminal_id=&user_id=&status=open|closed&date_from=&date_to=&page=&per_page=
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'terminal_id' => ['nullable', 'integer'],
            'user_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:open,closed'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ] + ListSort::rules(ShiftService::SORTS));

        return ShiftResource::collection($this->shifts->paginate($filters));
    }

    // GET /shifts/current?terminal_id= → { data: Shift with report | null }
    public function current(Request $request): JsonResponse
    {
        $request->validate(['terminal_id' => ['required', 'integer', 'exists:terminals,id']]);
        $shift = Shift::where('terminal_id', $request->integer('terminal_id'))->where('status', 'open')->first();

        return response()->json(['data' => $shift ? $this->withReport($shift)->resolve() : null]);
    }

    public function show(Shift $shift): ShiftResource
    {
        return $this->withReport($shift);
    }

    // POST /shifts { terminal_id, opening_float }
    public function store(OpenShiftRequest $request): JsonResponse
    {
        $data = $request->validated();
        $shift = $this->shifts->open($data['terminal_id'], $data['opening_float'], $request->user());

        return $this->withReport($shift)->additional(['message' => 'Shift opened.'])->response()->setStatusCode(201);
    }

    // POST /shifts/{shift}/cash { type: pay_in|pay_out, amount, reason }
    public function cash(CashMovementRequest $request, Shift $shift): ShiftResource
    {
        $data = $request->validated();

        return $this->withReport($this->shifts->cash($shift, $data['type'], $data['amount'] ?? null, $data['reason'], $request->user()))
            ->additional(['message' => ['pay_in' => 'Pay-in recorded.', 'pay_out' => 'Pay-out recorded.', 'no_sale' => 'No-sale opening recorded.'][$data['type']]]);
    }

    // POST /shifts/{shift}/close { counted_cash? , cash_count? [{ value (centavos), pieces }], notes? }
    public function close(CloseShiftRequest $request, Shift $shift): ShiftResource
    {
        $data = $request->validated();
        // the closed shift goes to the ERP right after the response (erp:sync sends it later if this can't)
        dispatch(fn () => app(ErpSyncService::class)->sendDue())->afterResponse();

        return $this->withReport($this->shifts->close($shift, $data['counted_cash'] ?? null, $data['notes'] ?? null, $request->user(), $data['cash_count'] ?? null))
            ->additional(['message' => 'Shift closed.']);
    }

    private function withReport(Shift $shift): ShiftResource
    {
        $shift = $this->shifts->load($shift);
        $resource = new ShiftResource($shift);
        $resource->report = $this->shifts->report($shift);
        // blind close: while the shift is open a cashier doesn't see what the drawer should hold, so the count is honest.
        // Managers (shift-list) still do. After the close the Z shows over / short.
        if ($shift->isOpen() && StoreSetting::current()->blind_close && ! request()->user()?->can('shift-list')) {
            $resource->report['blind'] = true;
            $resource->report['cash']['expected'] = null;
            $resource->report['cash']['cash_sales'] = null;
            $resource->report['cash']['cash_refunds'] = null;
            unset($resource->report['payments']['cash'], $resource->report['refunds']['cash']);
        }

        return $resource;
    }
}
