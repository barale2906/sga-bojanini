<?php

namespace Tests\Feature;

use App\Modules\Auth\Infrastructure\Persistence\Models\UserModel;
use App\Modules\Catalog\Infrastructure\Persistence\Models\GenericProductModel;
use App\Modules\Catalog\Infrastructure\Persistence\Models\ProductVariantModel;
use App\Modules\CostCenter\Infrastructure\Persistence\Models\CostCenterModel;
use App\Modules\Inventory\Infrastructure\Notifications\PendingSignaturesNotification;
use App\Modules\Inventory\Infrastructure\Notifications\ReceptionSignatureRequestedNotification;
use App\Modules\Inventory\Infrastructure\Persistence\Models\BatchModel;
use App\Modules\Inventory\Infrastructure\Persistence\Models\MovementDocumentModel;
use App\Modules\Inventory\Infrastructure\Persistence\Models\StockSummaryModel;
use App\Modules\Warehouse\Infrastructure\Persistence\Models\LocationModel;
use App\Modules\Warehouse\Infrastructure\Persistence\Models\WarehouseModel;
use App\Modules\Warehouse\Infrastructure\Persistence\Models\ZoneModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PendingSignatureTest extends TestCase
{
    use RefreshDatabase;

    private const SIGNATURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private const PASSWORD = 'Test1234!';

    private UserModel $admin;

    private WarehouseModel $warehouse;

    private LocationModel $location;

    private ProductVariantModel $variant;

    private BatchModel $batch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\RolesAndPermissionsSeeder']);
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\CatalogSeeder']);
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\CostCenterSeeder']);

        $this->admin     = UserModel::where('email', 'alexanderbarajas@gmail.com')->firstOrFail();
        $this->warehouse = WarehouseModel::create(['name' => 'Almacén Firmas', 'code' => 'ALM-FIR', 'is_active' => true]);
        $zone            = ZoneModel::create(['warehouse_id' => $this->warehouse->id, 'name' => 'Zona', 'code' => 'Z-FIR', 'type' => 'ambient', 'is_active' => true]);
        $this->location  = LocationModel::create(['zone_id' => $zone->id, 'name' => 'Ubicación', 'code' => 'U-FIR', 'is_active' => true]);
        $generic         = GenericProductModel::where('barcode', '000001')->firstOrFail();
        $this->variant   = ProductVariantModel::where('generic_product_id', $generic->id)->firstOrFail();

        $this->withHeaders($this->as($this->admin))->postJson('/api/v1/movements/entry', [
            'warehouse_id' => $this->warehouse->id,
            'items'        => [[
                'product_variant_id' => $this->variant->id,
                'location_id'        => $this->location->id,
                'lot_number'         => 'LOT-FIRMA',
                'expiration_date'    => now()->addYear()->format('Y-m-d'),
                'quantity_base'      => 50,
            ]],
        ])->assertStatus(201);

        $this->batch = BatchModel::where('lot_number', 'LOT-FIRMA')->firstOrFail();
    }

    public function test_lo_pendiente_queda_apartado_y_no_se_puede_usar_en_otra_salida(): void
    {
        $this->createPendingExit(40);

        $this->assertStock(total: 50, reserved: 40, available: 10);
        $this->assertEquals(50, $this->batch->fresh()->quantity_available);

        $this->postExit(20)->assertStatus(409);

        $this->withHeaders($this->as($this->admin))
            ->getJson("/api/v1/products/{$this->variant->id}/batches?warehouse_id={$this->warehouse->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.0.quantity_available', 50)
            ->assertJsonPath('data.0.quantity_reserved', 40)
            ->assertJsonPath('data.0.quantity_free', 10);
    }

    public function test_una_baja_no_puede_tomar_stock_apartado(): void
    {
        $this->createPendingExit(45);

        $this->withHeaders($this->as($this->admin))->postJson('/api/v1/movements/loss', [
            'warehouse_id'       => $this->warehouse->id,
            'product_variant_id' => $this->variant->id,
            'batch_id'           => $this->batch->id,
            'location_id'        => $this->location->id,
            'quantity'           => 10,
            'reason'             => 'Rotura',
        ])->assertStatus(409);
    }

    public function test_confirmar_libera_la_reserva_y_descuenta_una_sola_vez(): void
    {
        $documentId = $this->createPendingExit(40);

        $this->confirm($documentId)->assertStatus(200);

        $this->assertEquals(10, $this->batch->fresh()->quantity_available);
        $this->assertStock(total: 10, reserved: 0, available: 10);
    }

    public function test_anular_exige_motivo_libera_la_reserva_y_guarda_quien_anulo(): void
    {
        $documentId = $this->createPendingExit(40);

        $this->withHeaders($this->as($this->admin))
            ->postJson("/api/v1/movement-documents/{$documentId}/cancel", [])
            ->assertStatus(422);

        $this->withHeaders($this->as($this->admin))
            ->postJson("/api/v1/movement-documents/{$documentId}/cancel", ['reason' => 'No se entregó el producto'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancel_reason', 'No se entregó el producto')
            ->assertJsonPath('data.cancelled_by_name', $this->admin->name)
            ->assertJsonPath('data.movements.0.status', 'cancelled');

        $this->assertStock(total: 50, reserved: 0, available: 50);
        $this->confirm($documentId)->assertStatus(409);
    }

    public function test_solo_el_encargado_del_almacen_puede_anular(): void
    {
        $documentId = $this->createPendingExit(5);
        $operator   = $this->user('operador', 'operador_almacen', assigned: true);
        $outsider   = $this->user('jefe-ajeno', 'jefe_almacen');
        $manager    = $this->user('jefe', 'jefe_almacen', assigned: true);
        $payload    = ['reason' => 'Pedido anulado'];

        foreach ([$operator, $outsider] as $user) {
            $this->withHeaders($this->as($user))
                ->postJson("/api/v1/movement-documents/{$documentId}/cancel", $payload)
                ->assertStatus(403);
        }

        $this->withHeaders($this->as($manager))
            ->postJson("/api/v1/movement-documents/{$documentId}/cancel", $payload)
            ->assertStatus(200);
    }

    public function test_quien_recibe_firma_con_su_propio_usuario(): void
    {
        Notification::fake();
        $documentId = $this->createPendingExit(10);
        $receiver   = $this->user('receptor', 'personal_medico');
        $stranger   = $this->user('otro', 'personal_medico');
        $this->registerSignature($receiver);

        $this->prepare($documentId, $receiver->id)
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'pending_signature')
            ->assertJsonPath('data.delivery_signed', true)
            ->assertJsonPath('data.assigned_receiver_id', $receiver->id);

        Notification::assertSentTo($receiver, ReceptionSignatureRequestedNotification::class);
        $this->assertEquals(50, $this->batch->fresh()->quantity_available);

        $this->withHeaders($this->as($receiver))->getJson('/api/v1/movement-documents/assigned-to-me')
            ->assertStatus(200)->assertJsonPath('data.0.id', $documentId);
        $this->withHeaders($this->as($receiver))->getJson("/api/v1/movement-documents/{$documentId}/reception")
            ->assertStatus(200)->assertJsonPath('data.movements.0.batch_lot_number', 'LOT-FIRMA');

        $this->withHeaders($this->as($stranger))->getJson("/api/v1/movement-documents/{$documentId}/reception")->assertStatus(403);
        $this->withHeaders($this->as($stranger))->postJson("/api/v1/movement-documents/{$documentId}/sign-reception")->assertStatus(403);

        $this->withHeaders($this->as($receiver))->postJson("/api/v1/movement-documents/{$documentId}/sign-reception")
            ->assertStatus(200)->assertJsonPath('data.status', 'confirmed');

        $this->assertEquals(40, $this->batch->fresh()->quantity_available);
        $this->assertDatabaseHas('movement_signatures', ['movement_document_id' => $documentId, 'role' => 'received_by', 'user_id' => $receiver->id]);
        $this->assertDatabaseCount('movement_signatures', 2);
    }

    public function test_confirmar_conserva_la_firma_de_entrega_ya_registrada(): void
    {
        $documentId = $this->createPendingExit(10);
        $this->prepare($documentId, $this->user('receptor', 'personal_medico')->id)->assertStatus(200);

        $this->withHeaders($this->as($this->admin))
            ->postJson("/api/v1/movement-documents/{$documentId}/confirm", [
                'received_by' => ['name' => 'Externo', 'document' => '999', 'signature' => self::SIGNATURE],
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('movement_signatures', ['movement_document_id' => $documentId, 'role' => 'delivered_by', 'signer_name' => 'Entrega Uno']);
    }

    public function test_quien_recibe_no_puede_ser_quien_prepara(): void
    {
        $documentId = $this->createPendingExit(10);

        $this->prepare($documentId, $this->admin->id)->assertStatus(409);
    }

    public function test_avisos_consolidados_a_los_20_y_30_dias_y_despues_a_diario(): void
    {
        $manager = $this->user('jefe', 'jefe_almacen', assigned: true);
        $other   = $this->user('jefe-ajeno', 'jefe_almacen');
        $first   = $this->createPendingExit(1);
        $second  = $this->createPendingExit(1);
        $created = today();

        $check = function (int $days, int $expectedDocuments) use ($created, $manager) {
            $this->travelTo($created->copy()->addDays($days)->setTime(7, 0));
            Notification::fake();
            $this->artisan('sga:check-pending-signatures')->assertExitCode(0);
            // Una segunda ejecución el mismo día no repite el aviso.
            $this->artisan('sga:check-pending-signatures')->assertExitCode(0);

            if ($expectedDocuments === 0) {
                Notification::assertNothingSent();

                return;
            }

            Notification::assertSentToTimes($manager, PendingSignaturesNotification::class, 1);
            Notification::assertSentTo(
                $manager,
                PendingSignaturesNotification::class,
                fn (PendingSignaturesNotification $n) => count($n->toDatabase($manager)['items']) === $expectedDocuments,
            );
        };

        $check(19, 0);
        $check(20, 2);
        $check(21, 0);
        $check(29, 0);
        $check(30, 2);
        $check(31, 2);
        $check(45, 2);
        Notification::assertNotSentTo($other, PendingSignaturesNotification::class);

        $this->confirm($first)->assertStatus(200);
        $check(46, 1);

        $this->withHeaders($this->as($this->admin))
            ->postJson("/api/v1/movement-documents/{$second}/cancel", ['reason' => 'No se entregó'])
            ->assertStatus(200);
        $check(47, 0);
    }

    public function test_listado_y_resumen_de_pendientes(): void
    {
        $old = $this->createPendingExit(1);
        MovementDocumentModel::whereKey($old)->update(['created_at' => now()->subDays(31)]);
        $this->createPendingExit(1);
        $outsider = $this->user('jefe-ajeno', 'jefe_almacen');

        $this->withHeaders($this->as($this->admin))->getJson('/api/v1/movement-documents/pending-signatures')
            ->assertStatus(200)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $old)
            ->assertJsonPath('data.0.days_pending', 31)
            ->assertJsonPath('data.0.alert_level', 'overdue');

        $this->withHeaders($this->as($this->admin))->getJson('/api/v1/movement-documents/pending-signatures?level=overdue')
            ->assertJsonCount(1, 'data');

        $this->withHeaders($this->as($this->admin))->getJson('/api/v1/movement-documents/pending-signatures/summary')
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.warning', 1)
            ->assertJsonPath('data.overdue', 1);

        $this->withHeaders($this->as($outsider))->getJson('/api/v1/movement-documents/pending-signatures')
            ->assertJsonCount(0, 'data');
    }

    private function createPendingExit(int $quantity): int
    {
        return (int) $this->postExit($quantity)->assertStatus(201)->json('data.id');
    }

    private function postExit(int $quantity)
    {
        return $this->withHeaders($this->as($this->admin))->postJson('/api/v1/movements/exit', [
            'warehouse_id'   => $this->warehouse->id,
            'cost_center_id' => CostCenterModel::where('type', 'internal')->firstOrFail()->id,
            'items'          => [['generic_product_id' => $this->variant->generic_product_id, 'quantity' => $quantity]],
        ]);
    }

    private function confirm(int $documentId)
    {
        return $this->withHeaders($this->as($this->admin))->postJson("/api/v1/movement-documents/{$documentId}/confirm", [
            'delivered_by' => ['name' => 'Entrega', 'document' => '123', 'signature' => self::SIGNATURE],
            'received_by'  => ['name' => 'Recibe', 'document' => '456', 'signature' => self::SIGNATURE],
        ]);
    }

    private function prepare(int $documentId, int $receiverId)
    {
        return $this->withHeaders($this->as($this->admin))->postJson("/api/v1/movement-documents/{$documentId}/sign-delivery", [
            'receiver_user_id' => $receiverId,
            'delivered_by'     => ['name' => 'Entrega Uno', 'document' => '123', 'signature' => self::SIGNATURE],
        ]);
    }

    private function registerSignature(UserModel $user): void
    {
        $this->withHeaders($this->as($user))->putJson('/api/v1/auth/me/signature', [
            'current_password' => self::PASSWORD,
            'document_type'    => 'CC',
            'document_number'  => '55667788',
            'signature'        => self::SIGNATURE,
        ])->assertStatus(201);
    }

    private function user(string $name, string $role, bool $assigned = false): UserModel
    {
        $user = UserModel::create([
            'name'      => "Usuario {$name}",
            'email'     => "{$name}@test.sga.local",
            'password'  => bcrypt(self::PASSWORD),
            'is_active' => true,
        ]);
        $user->assignRole($role);

        if ($assigned) {
            $user->warehouses()->attach($this->warehouse->id);
        }

        return $user;
    }

    /** El guard de Sanctum cachea el usuario: se olvida antes de cambiarlo. */
    private function as(UserModel $user): array
    {
        Auth::forgetGuards();

        return $this->bearerAuthFor($user);
    }

    private function assertStock(int $total, int $reserved, int $available): void
    {
        $summary = StockSummaryModel::where('product_variant_id', $this->variant->id)
            ->where('warehouse_id', $this->warehouse->id)
            ->firstOrFail();

        $this->assertEquals(
            [$total, $reserved, $available],
            [$summary->total_quantity, $summary->reserved_quantity, $summary->available_quantity],
        );
    }
}
