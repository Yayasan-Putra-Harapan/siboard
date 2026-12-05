<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Sinkronisasi tabel cermin dari Master Data. Butuh scheduler berjalan:
|   produksi : cron `* * * * * php artisan schedule:run`
|   lokal    : php artisan schedule:work
*/
Schedule::command('master:sinkron --pemicu=jadwal')
    ->cron((string) config('master_data.jadwal'))
    ->withoutOverlapping()
    ->runInBackground();
