<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * A transaction that survives a clash with another till. When two transactions lock the same rows,
 * MySQL rolls one back (deadlock, or a lock wait past innodb_lock_wait_timeout); nothing of it was
 * kept, so running it again is safe. Laravel retries only the outermost transaction, and only on
 * those concurrency errors: a business rule or validation error is never retried.
 *
 * Use it for writes that lock shared rows: sales, returns, voids, stock documents, purchase-order
 * receipts, stock counts, shifts. The closure may run more than once, so it must have no effect
 * outside the database (no mail, HTTP or files).
 */
final class Tx
{
    public const ATTEMPTS = 3;

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function run(Closure $callback): mixed
    {
        return DB::transaction($callback, self::ATTEMPTS);
    }
}
