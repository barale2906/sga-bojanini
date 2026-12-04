<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\Auth\Infrastructure\Listeners\PruneInvalidDeviceToken;
use App\Modules\Inventory\Application\Services\LowStockAlertDigest;
use App\Modules\Inventory\Domain\Events\BatchesExpiringSoon;
use App\Modules\Inventory\Domain\Events\StockBelowReorderPoint;
use App\Modules\Inventory\Domain\Events\StockMovementCreated;
use App\Modules\Inventory\Infrastructure\Listeners\NotifyExpiringBatches;
use App\Modules\Inventory\Infrastructure\Listeners\NotifyLowStock;
use App\Modules\Inventory\Infrastructure\Listeners\UpdateStockSummary;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Una sola instancia por petición/job: agrupa los avisos de stock bajo.
        $this->app->scoped(LowStockAlertDigest::class);
    }

    public function boot(): void
    {
        // El super_administrador bypasea todos los checks de permisos de Spatie/Gate.
        // Patrón oficial recomendado por Spatie Permission.
        Gate::before(function ($user, string $ability): ?bool {
            return $user->hasRole('super_administrador') ? true : null;
        });

        Event::listen(StockMovementCreated::class, UpdateStockSummary::class);
        Event::listen(BatchesExpiringSoon::class, NotifyExpiringBatches::class);
        Event::listen(StockBelowReorderPoint::class, NotifyLowStock::class);
        Event::listen(NotificationFailed::class, PruneInvalidDeviceToken::class);

        Scramble::configure()
            ->withDocumentTransformers(function (OpenApi $openApi): void {
                $openApi->info->title = 'SGA Bojanini API';
                $openApi->info->version = config('scramble.info.version', '1.0.0');
                $openApi->secure(
                    SecurityScheme::http('bearer', 'JWT')
                );
            });
    }
}
