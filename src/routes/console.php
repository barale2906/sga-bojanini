<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('sga:check-expirations')
    ->dailyAt('06:00')
    ->name('sga:check-expirations');

// Solo verifica (sin --fix): registra en el log cualquier descuadre de inventario.
Schedule::command('sga:reconcile-inventory')
    ->dailyAt('05:30')
    ->name('sga:reconcile-inventory')
    ->withoutOverlapping();

Schedule::command('sga:check-asset-alerts')
    ->dailyAt('06:15')
    ->name('sga:check-asset-alerts');

Schedule::command('sga:check-sensor-calibrations')
    ->dailyAt('06:20')
    ->name('sga:check-sensor-calibrations');

Schedule::command('sga:check-reorder-points')
    ->dailyAt('06:30')
    ->name('sga:check-reorder-points');

Schedule::command('sga:analyze-conditions')
    ->everyThirtyMinutes()
    ->name('sga:analyze-conditions');

Schedule::command('sga:generate-condition-reports')
    ->dailyAt('23:00')
    ->name('sga:generate-condition-reports');

Schedule::command('sga:cleanup-report-exports')
    ->dailyAt('02:00')
    ->name('sga:cleanup-report-exports');

// Los pendientes de firma no se borran: se avisa al encargado del almacén.
Schedule::command('sga:check-pending-signatures')
    ->dailyAt('06:45')
    ->name('sga:check-pending-signatures')
    ->withoutOverlapping();

Schedule::command('medsys:sync-procedure-types')
    ->weeklyOn(1, '04:00')   // Lunes a las 4 AM
    ->name('medsys:sync-procedure-types')
    ->withoutOverlapping();

// Los tokens renovados quedan con un vencimiento corto en vez de borrarse
// (ver AuthController::refresh); aquí se eliminan los ya vencidos.
Schedule::command('sanctum:prune-expired --hours=24')
    ->dailyAt('02:30')
    ->name('sanctum:prune-expired');

// Las claves de idempotencia solo sirven mientras un cliente puede reintentar.
Schedule::command('model:prune', ['--model' => [\App\Modules\Shared\Infrastructure\Persistence\Models\IdempotencyKeyModel::class]])
    ->dailyAt('03:30')
    ->name('idempotency-keys:prune');
