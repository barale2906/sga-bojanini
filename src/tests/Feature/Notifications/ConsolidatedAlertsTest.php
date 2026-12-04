<?php

namespace Tests\Feature\Notifications;

use App\Modules\Auth\Infrastructure\Persistence\Models\UserModel;
use App\Modules\Catalog\Infrastructure\Persistence\Models\GenericProductModel;
use App\Modules\Catalog\Infrastructure\Persistence\Models\ProductVariantModel;
use App\Modules\Inventory\Application\Services\LowStockAlertDigest;
use App\Modules\Inventory\Domain\Events\StockBelowReorderPoint;
use App\Modules\Inventory\Infrastructure\Persistence\Models\BatchModel;
use App\Modules\Purchasing\Infrastructure\Notifications\ReorderSuggestionsNotification;
use App\Modules\Shared\Infrastructure\Notifications\BatchExpiringSoonNotification;
use App\Modules\Shared\Infrastructure\Notifications\StockBelowReorderNotification;
use App\Modules\Warehouse\Infrastructure\Persistence\Models\WarehouseModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ConsolidatedAlertsTest extends TestCase
{
    use RefreshDatabase;

    private UserModel $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\RolesAndPermissionsSeeder']);
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\CatalogSeeder']);
        $this->admin = UserModel::role('super_administrador')->firstOrFail();
    }

    public function test_varios_lotes_por_vencer_generan_un_solo_aviso(): void
    {
        Notification::fake();
        $this->createBatch('000002', 'LOT-B', 20);
        $this->createBatch('000001', 'LOT-A', 5);
        $this->createBatch('000001', 'LOT-LEJOS', 200);

        $this->artisan('sga:check-expirations')->assertSuccessful();

        $sent = Notification::sent($this->admin, BatchExpiringSoonNotification::class);
        $this->assertCount(1, $sent);

        $data = $sent->first()->toDatabase($this->admin);
        $this->assertSame(['LOT-A', 'LOT-B'], array_column($data['items'], 'batch_number'));
        $this->assertSame(5, $data['items'][0]['days_until_expiry']);
        $this->assertSame('critical', $data['severity']);

        $mail = implode("\n", $sent->first()->toMail($this->admin)->introLines);
        $this->assertStringContainsString('LOT-A', $mail);
        $this->assertStringContainsString('LOT-B', $mail);
    }

    public function test_sin_lotes_por_vencer_no_avisa(): void
    {
        Notification::fake();
        BatchModel::query()->delete();

        $this->artisan('sga:check-expirations')->assertSuccessful();

        Notification::assertNothingSent();
    }

    public function test_alertas_de_stock_de_una_operacion_se_agrupan(): void
    {
        Notification::fake();
        [$first, $second, $warehouse] = $this->stockFixtures();
        $digest = app(LowStockAlertDigest::class);

        $digest->batch(function () use ($digest, $first, $second, $warehouse) {
            event(new StockBelowReorderPoint($first, $warehouse, 8, 10));
            $digest->batch(fn () => event(new StockBelowReorderPoint($second, $warehouse, 3, 10)));
            event(new StockBelowReorderPoint($first, $warehouse, 6, 10));
            Notification::assertNothingSent();
        });

        $sent = Notification::sent($this->admin, StockBelowReorderNotification::class);
        $this->assertCount(1, $sent);
        $this->assertSame([6, 3], array_column($sent->first()->toDatabase($this->admin)['items'], 'current_stock'));
    }

    public function test_operacion_fallida_no_avisa_stock_bajo(): void
    {
        Notification::fake();
        [$first, , $warehouse] = $this->stockFixtures();
        $digest = app(LowStockAlertDigest::class);

        try {
            $digest->batch(function () use ($first, $warehouse) {
                event(new StockBelowReorderPoint($first, $warehouse, 1, 10));

                throw new \DomainException('falla');
            });
        } catch (\DomainException) {
        }

        $digest->batch(fn () => null);

        Notification::assertNothingSent();
    }

    public function test_correo_de_necesidad_de_compra_lista_todos_los_productos(): void
    {
        $suggestions = array_map(fn (int $i) => [
            'product_name' => "Producto {$i}", 'product_barcode' => null, 'current_stock' => 0,
            'daily_consumption' => 0, 'suggested_quantity' => 1, 'preferred_supplier' => null,
        ], range(1, 35));

        $mail = (new ReorderSuggestionsNotification($suggestions))->toMail($this->admin);

        $this->assertCount(35, $mail->introLines);
    }

    /** @return array{int, int, int} */
    private function stockFixtures(): array
    {
        $warehouse = WarehouseModel::create(['name' => 'Alm Digest', 'code' => 'ALM-DG', 'is_active' => true]);

        return [
            GenericProductModel::where('barcode', '000001')->firstOrFail()->id,
            GenericProductModel::where('barcode', '000002')->firstOrFail()->id,
            $warehouse->id,
        ];
    }

    private function createBatch(string $barcode, string $lot, int $days): void
    {
        $generic = GenericProductModel::where('barcode', $barcode)->firstOrFail();

        BatchModel::create([
            'product_variant_id' => ProductVariantModel::where('generic_product_id', $generic->id)->firstOrFail()->id,
            'lot_number'         => $lot,
            'expiration_date'    => now()->addDays($days)->format('Y-m-d'),
            'quantity_received'  => 10,
            'quantity_available' => 10,
            'status'             => 'active',
            'received_at'        => now(),
        ]);
    }
}
