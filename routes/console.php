<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Cron heartbeat. Records the timestamp of every scheduler tick so the admin
 * (and deploy checks) can confirm the once-a-minute cron is actually firing:
 * read Cache::get('cron_last_run'). Cheap, no external calls. If/when this
 * build adds real background work (order-status sweeps, queued webhooks), hang
 * it off the same schedule here.
 */
Schedule::call(function () {
    Cache::put('cron_last_run', now()->toIso8601String());
})->everyMinute()->name('cron-heartbeat');
