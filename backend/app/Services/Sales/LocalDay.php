<?php

namespace App\Services\Sales;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// The store's calendar day (config app.store_timezone, default Asia/Manila) while timestamps are stored
// in the app timezone (UTC): a date filter becomes UTC bounds, and reports group by the local day.
final class LocalDay
{
    public static function tz(): string
    {
        return config('app.store_timezone', 'Asia/Manila');
    }

    public static function start(string $date): Carbon
    {
        return Carbon::parse($date, self::tz())->startOfDay()->setTimezone(config('app.timezone'));
    }

    public static function end(string $date): Carbon
    {
        return Carbon::parse($date, self::tz())->addDay()->startOfDay()->setTimezone(config('app.timezone'));
    }

    public static function today(): string
    {
        return now(self::tz())->toDateString();
    }

    // SQL for the local date of a timestamp column (fixed offset: Asia/Manila has no DST)
    public static function sql(string $column): string
    {
        $offset = now(self::tz())->getOffset() - now(config('app.timezone'))->getOffset();

        return DB::connection()->getDriverName() === 'sqlite'
            ? "date({$column}, '{$offset} seconds')"
            : "DATE(DATE_ADD({$column}, INTERVAL {$offset} SECOND))";
    }
}
