<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Modules\Auth\Infrastructure\Persistence\Models\UserModel;
use App\Modules\Catalog\Infrastructure\Persistence\Models\GenericProductModel;
use App\Modules\Catalog\Infrastructure\Persistence\Models\ProductVariantModel;
use App\Modules\Inventory\Infrastructure\Persistence\Models\MovementDocumentModel;
use App\Modules\Inventory\Infrastructure\Persistence\Models\StockMovementModel;
use App\Modules\Shared\Infrastructure\Jobs\GenerateReportExportJob;
use App\Modules\Warehouse\Infrastructure\Persistence\Models\WarehouseModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Un PDF con muchas filas agota la memoria del servidor: los grandes se
 * generan en la cola con más memoria y los enormes se rechazan indicando cómo
 * seguir.
 */
class PdfLimitTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    private UserModel $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\RolesAndPermissionsSeeder']);
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\CatalogSeeder']);

        $this->admin = UserModel::where('email', 'alexanderbarajas@gmail.com')->firstOrFail();
        $this->token = $this->admin->createToken('test', $this->admin->getAllPermissions()->pluck('name')->toArray())->plainTextToken;

        $this->createMovements(3);
    }

    private function createMovements(int $count): void
    {
        $warehouse = WarehouseModel::create(['name' => 'Bodega', 'code' => 'BOD-01', 'is_active' => true]);
        $product = GenericProductModel::firstOrFail();
        $variant = ProductVariantModel::firstOrCreate(['generic_product_id' => $product->id], ['is_active' => true]);

        $document = MovementDocumentModel::create([
            'document_number' => 'ENT-PRUEBA-1',
            'document_type'   => 'entry',
            'warehouse_id'    => $warehouse->id,
            'user_id'         => $this->admin->id,
            'status'          => 'confirmed',
        ]);

        for ($i = 0; $i < $count; $i++) {
            StockMovementModel::create([
                'movement_document_id' => $document->id,
                'warehouse_id'         => $warehouse->id,
                'product_variant_id'   => $variant->id,
                'movement_type'        => 'entry',
                'quantity'             => 1,
                'movement_date'        => now(),
                'user_id'              => $this->admin->id,
                'status'               => 'confirmed',
            ]);
        }
    }

    private function report(string $format): \Illuminate\Testing\TestResponse
    {
        return $this->withHeaders(['Authorization' => "Bearer {$this->token}"])
            ->getJson("/api/v1/reports/movements?format={$format}");
    }

    public function test_un_pdf_por_encima_del_tope_se_rechaza_indicando_como_seguir(): void
    {
        config(['sga.reports.pdf_max_rows' => 2]);
        Queue::fake();

        $this->report('pdf')
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'El informe tiene 3 filas y en PDF el máximo es 2. Acote las fechas o los filtros, o genérelo en Excel.');

        Queue::assertNothingPushed();
        $this->assertDatabaseCount('report_exports', 0);
    }

    public function test_el_tope_no_aplica_a_excel_ni_a_un_pdf_dentro_del_limite(): void
    {
        config(['sga.reports.pdf_max_rows' => 2]);
        $this->report('excel')->assertOk();

        config(['sga.reports.pdf_max_rows' => 3]);
        $this->report('pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_un_pdf_grande_va_a_la_cola_y_el_excel_se_descarga(): void
    {
        config(['sga.reports.pdf_async_row_threshold' => 2]);
        Queue::fake();

        $this->report('pdf')->assertStatus(202)->assertJsonPath('data.mode', 'async');
        $this->report('excel')->assertOk();

        Queue::assertPushed(GenerateReportExportJob::class, 1);
    }

    public function test_la_cola_amplia_la_memoria_para_un_pdf_sin_reducir_una_mayor(): void
    {
        $original = ini_get('memory_limit');
        Queue::fake();
        config(['sga.reports.pdf_async_row_threshold' => 2]);
        $exportId = $this->report('pdf')->json('data.export_id');

        try {
            ini_set('memory_limit', '1G');

            config(['sga.reports.pdf_memory_limit' => '2G']);
            app()->call([new GenerateReportExportJob($exportId), 'handle']);
            $this->assertSame('2G', ini_get('memory_limit'));

            config(['sga.reports.pdf_memory_limit' => '512M']);
            app()->call([new GenerateReportExportJob($exportId), 'handle']);
            $this->assertSame('2G', ini_get('memory_limit'));
        } finally {
            ini_set('memory_limit', $original);
        }
    }

    public function test_una_peticion_web_no_cambia_el_limite_de_memoria(): void
    {
        $original = ini_get('memory_limit');
        config(['sga.reports.pdf_memory_limit' => '2G']);

        $this->report('pdf')->assertOk();

        $this->assertSame($original, ini_get('memory_limit'));
    }
}
