<?php

use App\Modules\Inventory\Domain\Services\StockCalculator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Gestión de comprobantes pendientes de firma:
 *  - estado `cancelled`: anular conserva el registro en lugar de borrarlo;
 *  - receptor asignado, datos de la anulación y control de alertas;
 *  - anular queda en manos del encargado del almacén, no del operador;
 *  - el stock pendiente de firma pasa a figurar como apartado.
 */
return new class extends Migration
{
    private const STATUSES = ['pending_signature', 'confirmed', 'cancelled'];

    public function up(): void
    {
        Schema::table('movement_documents', function (Blueprint $table) {
            $table->enum('status', self::STATUSES)->default('confirmed')->change();

            $table->foreignId('assigned_receiver_id')->nullable()->constrained('users');
            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            // Último umbral de antigüedad avisado y día del último aviso.
            $table->unsignedSmallInteger('signature_alert_stage')->default(0);
            $table->date('signature_alerted_on')->nullable();
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->enum('status', self::STATUSES)->default('confirmed')->change();
            $table->index(['status', 'batch_id', 'warehouse_id'], 'idx_mov_status_batch_wh');
        });

        $this->revokeCancelFromOperators();
        $this->reserveExistingPendingStock();
    }

    public function down(): void
    {
        // Los comprobantes anulados no caben en el estado anterior: se conservan
        // como pendientes antes de reducir las opciones.
        DB::table('stock_movements')->where('status', 'cancelled')->update(['status' => 'pending_signature']);
        DB::table('movement_documents')->where('status', 'cancelled')->update(['status' => 'pending_signature']);

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex('idx_mov_status_batch_wh');
            $table->enum('status', ['pending_signature', 'confirmed'])->default('confirmed')->change();
        });

        Schema::table('movement_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_receiver_id');
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['cancelled_at', 'cancel_reason', 'signature_alert_stage', 'signature_alerted_on']);
            $table->enum('status', ['pending_signature', 'confirmed'])->default('confirmed')->change();
        });
    }

    private function revokeCancelFromOperators(): void
    {
        $role = Role::where('name', 'operador_almacen')->where('guard_name', 'web')->first();

        if ($role !== null && $role->permissions()->where('name', 'movimientos.cancelar')->exists()) {
            $role->revokePermissionTo('movimientos.cancelar');
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    private function reserveExistingPendingStock(): void
    {
        $calculator = app(StockCalculator::class);

        DB::table('stock_movements')
            ->where('status', 'pending_signature')
            ->distinct()
            ->get(['product_variant_id', 'warehouse_id'])
            ->each(fn ($pair) => $calculator->recalculateSummary((int) $pair->product_variant_id, (int) $pair->warehouse_id));
    }
};
