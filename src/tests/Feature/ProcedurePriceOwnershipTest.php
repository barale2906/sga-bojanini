<?php

namespace Tests\Feature;

use App\Modules\Auth\Infrastructure\Persistence\Models\UserModel;
use App\Modules\CostCenter\Infrastructure\Persistence\Models\MedicalServiceModel;
use App\Modules\CostCenter\Infrastructure\Persistence\Models\ProcedurePriceModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Una tarifa solo se cambia a través de su propio procedimiento. */
class ProcedurePriceOwnershipTest extends TestCase
{
    use RefreshDatabase;

    private array $auth;
    private ProcedurePriceModel $price;
    private MedicalServiceModel $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\RolesAndPermissionsSeeder']);
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\CostCenterSeeder']);
        $this->auth = $this->bearerAuthFor(UserModel::where('email', 'alexanderbarajas@gmail.com')->firstOrFail());

        $owner       = MedicalServiceModel::where('code', 'CONS-GEN')->firstOrFail();
        $this->other = MedicalServiceModel::where('code', 'CONS-PED')->firstOrFail();
        $this->price = ProcedurePriceModel::create([
            'medical_service_id' => $owner->id,
            'unit_price'         => 1000,
            'effective_from'     => '2026-01-01',
            'is_active'          => true,
        ]);
    }

    public function test_no_se_edita_desde_otro_procedimiento(): void
    {
        $this->putJson($this->url(), ['unit_price' => 5, 'effective_from' => '2026-01-01'], $this->auth)
            ->assertStatus(404);

        $this->assertSame($this->price->medical_service_id, $this->price->fresh()->medical_service_id);
        $this->assertEquals(1000, $this->price->fresh()->unit_price);
    }

    public function test_no_se_elimina_desde_otro_procedimiento(): void
    {
        $this->deleteJson($this->url(), [], $this->auth)->assertStatus(404);

        $this->assertNotSoftDeleted('procedure_prices', ['id' => $this->price->id]);
    }

    private function url(): string
    {
        return "/api/v1/procedures/{$this->other->id}/prices/{$this->price->id}";
    }
}
