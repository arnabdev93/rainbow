<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
/*
// Pull Ad Sets from Meta (needs the Laravel scheduler cron: * * * * * php artisan schedule:run)
Artisan::command('adsets:sync', function (\App\Services\AdSetService $service) {
    try {
        $r = $service->syncFromMeta();
        $this->info("Ad Sets synced: {$r['created']} new, {$r['updated']} updated ({$r['total']} fetched).");
    } catch (\Throwable $e) {
        $this->error($e->getMessage());

        return 1;
    }
})->purpose('Sync Ad Sets from the connected Meta Ad Account');
\Illuminate\Support\Facades\Schedule::command('adsets:sync')->hourly()->withoutOverlapping();
*/

Schedule::command('followups:remind')->everyMinute()->withoutOverlapping();

Artisan::command('ads:sync', function (\App\Services\AdService $service) {
    try {
        $r = $service->syncFromMeta();
        $this->info("Ads synced: {$r['created']} new, {$r['updated']} updated ({$r['total']} fetched).");
    } catch (\Throwable $e) {
        $this->error($e->getMessage());

        return 1;
    }
})->purpose('Sync Ads from the connected Meta Ad Account');

Schedule::command('ads:sync')->hourly()->withoutOverlapping();
