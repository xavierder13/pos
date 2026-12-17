<?php

use App\Models\ErpSetting;
use App\Services\Erp\ErpSyncService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// POS ↔ ERP: closed shifts that are due go up every 5 minutes; items, prices, customers and stock come down every 15
Artisan::command('erp:sync', function (ErpSyncService $sync) {
    $r = $sync->sendDue();
    $this->info($r === null ? 'Another sync is running.' : "Sent {$r['sent']}: {$r['posted']} posted, {$r['failed']} not posted.");
})->purpose('Send closed shifts that are due to the ERP');

Artisan::command('erp:pull', function (ErpSyncService $sync) {
    if (! ErpSetting::connected()) {
        $this->info('Not connected to an ERP.');

        return;
    }
    $run = $sync->pull();
    $this->info("Pull {$run->status}: ".json_encode($run->counts).' '.($run->message ?? ''));
})->purpose('Pull items, prices, customers and stock from the ERP');

Schedule::command('erp:sync')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('erp:pull')->everyFifteenMinutes()->withoutOverlapping();
