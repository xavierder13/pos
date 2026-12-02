<?php

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Http\Middleware\CheckSessionActivity;
use App\Models\Location;
use App\Models\Product;
use App\Models\SessionSetting;
use App\Models\StockLevel;
use App\Models\User;
use App\Support\Tx;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PDOException;

/**
 * What keeps many tills posting at once fast and failure-free (2026-12-02 load test): clashing
 * transactions are retried, stock rows are created and locked in one order, and per-request
 * bookkeeping writes are kept off the hot path.
 */
class ConcurrencyTest extends ApiTestCase
{
    private function deadlock(): QueryException
    {
        return new QueryException('mysql', 'select * from stock_levels for update', [],
            new PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction'));
    }

    public function test_a_deadlock_victim_is_run_again(): void
    {
        $tries = 0;
        $levels = [];
        // Laravel retries only the outermost transaction (as in a request), so step out of the test's
        // wrapping one; nothing is written, so nothing outlives the test
        $wrapped = DB::transactionLevel();
        while (DB::transactionLevel() > 0) {
            DB::commit();
        }
        try {
            $result = Tx::run(function () use (&$tries, &$levels) {
                $tries++;
                $levels[] = DB::transactionLevel();
                if ($tries === 1) {
                    throw $this->deadlock();
                }

                return 'saved';
            });
        } finally {
            while (DB::transactionLevel() < $wrapped) {
                DB::beginTransaction();
            }
        }

        $this->assertSame('saved', $result);
        $this->assertSame(2, $tries);
        $this->assertSame([1, 1], $levels, 'each try is a fresh transaction (the first was rolled back)');
    }

    public function test_a_business_rule_error_is_not_retried(): void
    {
        $tries = 0;
        try {
            Tx::run(function () use (&$tries) {
                $tries++;
                throw new BusinessRuleException('No.');
            });
        } catch (BusinessRuleException) {
        }

        $this->assertSame(1, $tries);
    }

    public function test_a_document_to_a_new_location_creates_its_stock_rows_in_product_order(): void
    {
        $this->actingAsAdmin();
        $store = Location::factory()->create();
        [$a, $b, $c] = Product::factory()->count(3)->create();

        // lines given out of product order; the ledger is written in product order (the lock order)
        $this->postJson('/api/inventory/receipts', ['location_id' => $store->id, 'lines' => [
            ['product_id' => $c->id, 'quantity' => 3], ['product_id' => $a->id, 'quantity' => 1], ['product_id' => $b->id, 'quantity' => 2],
        ]])->assertCreated()
            ->assertJsonPath('data.movements.0.product.id', $a->id)
            ->assertJsonPath('data.movements.2.product.id', $c->id);

        $this->assertSame(3, StockLevel::where('location_id', $store->id)->count());
        $this->assertSame(3.0, (float) StockLevel::where('location_id', $store->id)->where('product_id', $c->id)->value('quantity'));
    }

    public function test_session_activity_is_written_at_most_once_a_minute(): void
    {
        SessionSetting::current()->update(['idle_timeout_minutes' => 10]);
        $user = User::factory()->create(['password' => 'secret-password']);
        $token = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'secret-password'])->json('access_token');
        $key = 'session_activity:'.$user->tokens()->value('id');
        $first = Cache::get($key);

        $this->travel(30)->seconds();
        $this->withToken($token)->getJson('/api/auth/ping')->assertOk();
        $this->assertSame($first, Cache::get($key), 'no write within the minute');

        $this->travel(31)->seconds();
        $this->withToken($token)->getJson('/api/auth/ping')->assertOk();
        $this->assertGreaterThan($first, Cache::get($key), 'written once the minute is up');
    }

    public function test_a_lost_activity_record_ends_an_old_session_but_not_a_new_one(): void
    {
        SessionSetting::current()->update(['idle_timeout_minutes' => 10]);
        $user = User::factory()->create(['password' => 'secret-password']);
        $token = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'secret-password'])->json('access_token');
        $key = 'session_activity:'.$user->tokens()->value('id');

        // a cache restart within the idle window: the session goes on (and is recorded again)
        $this->travel(5)->minutes();
        Cache::forget($key);
        $this->withToken($token)->getJson('/api/auth/ping')->assertOk();
        $this->assertNotNull(Cache::get($key));

        // past the idle window with no record: it can't be shown active, so it ends
        $this->travel(15)->minutes();
        Cache::forget($key);
        $this->withToken($token)->getJson('/api/auth/init')
            ->assertStatus(401)->assertJsonPath('message', CheckSessionActivity::IDLE_MESSAGE);
    }

    public function test_the_token_is_not_written_on_every_request(): void
    {
        $user = User::factory()->create(['password' => 'secret-password']);
        $token = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'secret-password'])->json('access_token');

        $this->withToken($token)->getJson('/api/auth/ping')->assertOk();

        $this->assertNull($user->tokens()->value('last_used_at'));
        $this->assertSame(60, CheckSessionActivity::TOUCH_EVERY);
    }
}
