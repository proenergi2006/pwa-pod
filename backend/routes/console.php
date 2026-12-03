<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Lihat App\Console\Commands\PruneLocationPings — tanpa ini pod_location_pings
// tumbuh tanpa batas selama app dipakai.
Schedule::command('pod:prune-location-pings')->daily();
