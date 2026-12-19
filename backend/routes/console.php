<?php

use App\Http\Controllers\Api\BackupController;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/* Backup & restore: "php artisan shop:backup" makes a backup now; the scheduler makes one every night. */
Artisan::command('shop:backup', function () {
    $this->info('Backup written: '.BackupController::make('auto'));
})->purpose('Write a full database backup to storage/app/backups');

Schedule::command('shop:backup')->dailyAt('02:00');
