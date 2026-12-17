<?php

namespace App\Http\Controllers\API\Erp;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\ErpPullRun;
use App\Models\ErpSetting;
use App\Models\ErpShiftUpload;
use App\Models\Location;
use App\Services\Erp\ErpClient;
use App\Services\Erp\ErpSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * POS ↔ ERP: Administration → ERP Connection and the sync log.
 *   GET  /erp/connection             settings (never the secret) + outbox counts + last pull       erp-connection-edit|erp-sync-list
 *   PUT  /erp/connection             { enabled, base_url, client_id, client_secret? (blank = keep) } erp-connection-edit
 *   POST /erp/connection/test        sign in to the ERP, read each mapped location's ERP store     erp-connection-edit
 *   GET  /erp/uploads?status=&page=  the shift outbox                                              erp-sync-list
 *   POST /erp/uploads/send           send every pending / failed upload now                        erp-sync-run
 *   POST /erp/uploads/{upload}/retry send one now                                                  erp-sync-run
 *   GET  /erp/pulls?page=            pull runs                                                     erp-sync-list
 *   POST /erp/pulls                  pull items, prices, customers and stock now                    erp-sync-run
 */
class ErpController extends Controller
{
    public function __construct(private readonly ErpSyncService $sync) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->state()]);
    }

    public function update(Request $request): JsonResponse
    {
        $setting = ErpSetting::current();
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'base_url' => ['nullable', 'string', 'max:255', 'url:http,https'],
            'client_id' => ['nullable', 'string', 'max:100'],
            'client_secret' => ['nullable', 'string', 'max:255'],
        ]);
        if (($data['client_secret'] ?? '') === '') {
            unset($data['client_secret']);   // blank keeps the stored one…
            // …but not for another ERP: a changed address or client must come with its secret, so the stored one is never
            // sent to a server it wasn't made for
            if ($setting->client_secret && (($data['base_url'] ?? null) !== $setting->base_url || ($data['client_id'] ?? null) !== $setting->client_id)) {
                return response()->json(['message' => 'Enter the client secret again when the ERP address or client ID changes.',
                    'errors' => ['client_secret' => ['Enter the secret for this ERP address and client.']]], 422);
            }
        }
        $secret = $data['client_secret'] ?? $setting->client_secret;
        if ($data['enabled'] && (empty($data['base_url']) || empty($data['client_id']) || ! $secret)) {
            return response()->json(['message' => 'Enter the ERP address, client ID and secret before turning the connection on.',
                'errors' => ['base_url' => ['Required to connect.']]], 422);
        }
        $setting->update($data);

        return response()->json(['data' => $this->state(), 'message' => 'ERP connection saved.']);
    }

    public function test(): JsonResponse
    {
        $client = new ErpClient(ErpSetting::current());
        $client->token(fresh: true);
        $stores = Location::whereNotNull('erp_store_code')->orderBy('code')->get(['id', 'code', 'name', 'erp_store_code'])
            ->map(function (Location $l) use ($client) {
                try {
                    $store = $client->get('pos/stores/'.rawurlencode($l->erp_store_code))['data'];

                    return ['location' => $l->only(['id', 'code', 'name']), 'ok' => true, 'store' => $store];
                } catch (BusinessRuleException $e) {
                    return ['location' => $l->only(['id', 'code', 'name']), 'ok' => false, 'message' => $e->getMessage()];
                }
            });

        return response()->json(['data' => ['signed_in' => true, 'stores' => $stores], 'message' => 'Signed in to the ERP.']);
    }

    public function uploads(Request $request): JsonResponse
    {
        $f = $request->validate(['status' => ['nullable', Rule::in(ErpShiftUpload::STATUSES)], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $page = ErpShiftUpload::with('shift:id,terminal_id,z_number,opened_at,closed_at', 'shift.terminal:id,code,location_id', 'shift.terminal.location:id,code,name')
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->orderByDesc('id')->paginate((int) ($f['per_page'] ?? 25));

        return response()->json([
            'data' => collect($page->items())->map(fn (ErpShiftUpload $u) => [
                'id' => $u->id, 'status' => $u->status, 'attempts' => $u->attempts, 'message' => $u->message, 'http_status' => $u->http_status,
                'erp_shift_id' => $u->erp_shift_id, 'next_attempt_at' => $u->next_attempt_at?->toIso8601String(),
                'sent_at' => $u->sent_at?->toIso8601String(), 'posted_at' => $u->posted_at?->toIso8601String(),
                'shift' => $u->shift ? ['id' => $u->shift->id, 'z_number' => $u->shift->z_number, 'opened_at' => $u->shift->opened_at?->toIso8601String(),
                    'closed_at' => $u->shift->closed_at?->toIso8601String(), 'terminal' => $u->shift->terminal?->code,
                    'location' => $u->shift->terminal?->location?->only(['id', 'code', 'name'])] : null,
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function send(): JsonResponse
    {
        $result = $this->sync->sendDue(all: true);
        if ($result === null) {
            return response()->json(['message' => 'A sync with the ERP is running. Try again in a minute.'], 422);
        }

        return response()->json(['data' => $result, 'message' => "{$result['posted']} posted, {$result['failed']} not posted."]);
    }

    public function retry(ErpShiftUpload $upload): JsonResponse
    {
        $upload = $this->sync->retry($upload);

        return response()->json(['data' => ['id' => $upload->id, 'status' => $upload->status, 'message' => $upload->message],
            'message' => $upload->status === 'posted' ? 'Posted in the ERP.' : 'Not posted: '.$upload->message], $upload->status === 'posted' ? 200 : 422);
    }

    public function pulls(Request $request): JsonResponse
    {
        $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $page = ErpPullRun::with('user:id,name')->orderByDesc('id')->paginate((int) $request->input('per_page', 25));

        return response()->json([
            'data' => collect($page->items())->map(fn (ErpPullRun $r) => self::run($r))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function pull(Request $request): JsonResponse
    {
        $run = $this->sync->pull($request->user());

        return response()->json(['data' => self::run($run->load('user:id,name')), 'message' => $run->status === 'ok' ? 'Pulled from the ERP.' : $run->message],
            $run->status === 'ok' ? 200 : 422);
    }

    /**
     * @return array<string, mixed>
     */
    private static function run(ErpPullRun $r): array
    {
        return ['id' => $r->id, 'status' => $r->status, 'counts' => $r->counts, 'message' => $r->message, 'user' => $r->user?->only(['id', 'name']),
            'started_at' => $r->started_at?->toIso8601String(), 'finished_at' => $r->finished_at?->toIso8601String()];
    }

    /**
     * @return array<string, mixed>
     */
    private function state(): array
    {
        $s = ErpSetting::current();
        $last = ErpPullRun::orderByDesc('id')->first();

        return [
            'enabled' => (bool) $s->enabled,
            'connected' => ErpSetting::connected(),
            'base_url' => $s->base_url,
            'client_id' => $s->client_id,
            'has_secret' => (bool) $s->client_secret,
            'last_pull_at' => $s->last_pull_at?->toIso8601String(),
            'last_pull' => $last ? self::run($last) : null,
            'uploads' => ErpShiftUpload::selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'),
            'locations' => Location::where('active', true)->orderBy('code')->get(['id', 'code', 'name', 'type', 'erp_store_code']),
        ];
    }
}
