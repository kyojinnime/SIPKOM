<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Pengajuan kompensasi yang tidak ditanggapi 3 hari menjadi kedaluwarsa
Schedule::command('pengajuan:kedaluwarsa')->hourly();
