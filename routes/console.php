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

// Pull Ads (and their parent Ad Sets) from Meta. Skips quietly (exit 0) when Meta is not connected yet,
// so the hourly scheduler run does not write an error to laravel.log every hour.
Artisan::command('ads:sync', function (\App\Services\AdService $service) {
    // try {
    //     $r = $service->syncFromMeta();
    //     $this->info("Ads synced: {$r['created']} new, {$r['updated']} updated ({$r['total']} fetched).");
    // } catch (\Throwable $e) {
    //     $this->error($e->getMessage());

    //     return 1;
    // }
    $connected = trim((string) (\App\Models\CrmSetting::getValue('meta_oauth_user_token') ?: \App\Models\CrmSetting::getValue('meta_access_token', ''))) !== '';
    $hasAccount = trim((string) \App\Models\CrmSetting::getValue('meta_ad_account_id', '')) !== ''
        || ! empty(\App\Models\CrmSetting::getJson('meta_discovered_ad_accounts', []));

    if (! $connected || ! $hasAccount) {
        \Log::info('Ads sync skipped: Meta is not connected or no Ad Account is selected.');
        $this->warn('Ads sync skipped: Meta is not connected or no Ad Account is selected.');

        return 0;
    }

    try {
        $r = $service->syncFromMeta();
        $this->info("Ads synced: {$r['created']} new, {$r['updated']} updated ({$r['total']} fetched).");
        \Log::info("Ads synced: {$r['created']} new, {$r['updated']} updated ({$r['total']} fetched).");
    } catch (\Throwable $e) {
        $this->error($e->getMessage());
        \Log::info($e->getMessage());
        return 1; // real Meta/API failure: keep it visible in the log
    }

    return 0;
})->purpose('Sync Ads from the connected Meta Ad Account');

Schedule::command('ads:sync')->hourly()->withoutOverlapping();