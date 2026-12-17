<?php

namespace App\Services\Erp;

use App\Exceptions\BusinessRuleException;
use App\Models\ErpSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * The ERP's Integration API (`~/projects/erp`, docs/INTEGRATION-API.md): an OAuth2 client-credentials token, cached until
 * shortly before it expires, then bearer calls under /api/v1. Errors become ErpException with a message for the sync log.
 */
class ErpClient
{
    private const TIMEOUT = 20;

    public function __construct(private readonly ?ErpSetting $setting = null) {}

    private function settings(): ErpSetting
    {
        $s = $this->setting ?? ErpSetting::current();
        if (! $s->base_url || ! $s->client_id || ! $s->client_secret) {
            throw new BusinessRuleException('Enter the ERP address, client ID and secret first (Administration → ERP Connection).');
        }

        return $s;
    }

    private function url(string $path): string
    {
        return rtrim($this->settings()->base_url, '/').'/api/'.ltrim($path, '/');
    }

    private function tokenKey(): string
    {
        $s = $this->settings();

        return 'erp-token:'.sha1($s->base_url.'|'.$s->client_id.'|'.$s->updated_at);
    }

    public function token(bool $fresh = false): string
    {
        if ($fresh) {
            Cache::forget($this->tokenKey());
        }
        if ($token = Cache::get($this->tokenKey())) {
            return $token;
        }
        $s = $this->settings();
        try {
            $res = Http::timeout(self::TIMEOUT)->withoutRedirecting()->acceptJson()->asJson()
                ->post($this->url('oauth/token'), ['grant_type' => 'client_credentials', 'client_id' => $s->client_id, 'client_secret' => $s->client_secret]);
        } catch (ConnectionException) {
            throw new ErpException('The ERP could not be reached. Check its address and the network.');
        }
        if (! $res->successful() || ! $res->json('access_token')) {
            throw new ErpException($res->status() === 401
                ? 'The ERP refused the client ID or secret (Administration → ERP Connection).'
                : 'The ERP did not issue a token ('.$res->status().').', $res->status());
        }
        Cache::put($this->tokenKey(), $res->json('access_token'), max(60, (int) $res->json('expires_in', 3600) - 60));

        return $res->json('access_token');
    }

    private function request(array $headers = []): PendingRequest
    {
        return Http::timeout(self::TIMEOUT)->withoutRedirecting()->acceptJson()->asJson()->withToken($this->token())->withHeaders($headers);
    }

    /** One call; a 401 (token expired or revoked) gets one fresh token and a retry. */
    private function send(string $method, string $path, array $data = [], array $headers = []): Response
    {
        try {
            $res = $this->request($headers)->send($method, $this->url($path), $method === 'GET' ? ['query' => $data] : ['json' => $data]);
            if ($res->status() === 401) {
                $this->token(fresh: true);
                $res = $this->request($headers)->send($method, $this->url($path), $method === 'GET' ? ['query' => $data] : ['json' => $data]);
            }
        } catch (ConnectionException) {
            throw new ErpException('The ERP could not be reached. Check its address and the network.');
        }

        return $res;
    }

    /**
     * @return array<string, mixed>
     */
    public function get(string $path, array $query = []): array
    {
        $res = $this->send('GET', 'v1/'.ltrim($path, '/'), $query);
        if (! $res->successful()) {
            throw ErpException::from($res);
        }

        return $res->json() ?? [];
    }

    /**
     * Every row of a cursor-paged v1 list (optionally only those changed since a time).
     *
     * @return \Generator<int, array<string, mixed>>
     */
    public function each(string $path, array $query = []): \Generator
    {
        $cursor = null;
        do {
            $page = $this->get($path, $query + ['limit' => 500] + ($cursor ? ['cursor' => $cursor] : []));
            foreach ($page['data'] ?? [] as $row) {
                yield $row;
            }
            $cursor = $page['meta']['next_cursor'] ?? null;
        } while (($page['meta']['has_more'] ?? false) && $cursor);
    }

    /** A write: the raw response (the caller reads 200 / 201 / 202 / 422 itself). */
    public function post(string $path, array $data, ?string $idempotencyKey = null): Response
    {
        return $this->send('POST', 'v1/'.ltrim($path, '/'), $data, $idempotencyKey ? ['Idempotency-Key' => $idempotencyKey] : []);
    }
}
