<?php

use App\Modules\Inventory\Infrastructure\Http\Controllers\BatchController;
use App\Modules\Inventory\Infrastructure\Http\Controllers\MovementController;
use App\Modules\Inventory\Infrastructure\Http\Controllers\PendingSignatureController;
use App\Modules\Inventory\Infrastructure\Http\Controllers\StockController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'user.is_active'])->prefix('v1')->group(function () {
    Route::get('batches', [BatchController::class, 'index'])->middleware('permission:lotes.ver');
    Route::get('batches/expiring', [BatchController::class, 'expiring'])->middleware('permission:lotes.ver');
    Route::get('batches/expired', [BatchController::class, 'expired'])->middleware('permission:lotes.ver');
    Route::get('batches/{id}', [BatchController::class, 'show'])->middleware('permission:lotes.ver');
    Route::get('products/{id}/batches', [BatchController::class, 'byProduct'])->middleware('permission:lotes.ver');

    Route::get('stock', [StockController::class, 'index'])->middleware('permission:stock.ver');
    Route::get('stock/summary', [StockController::class, 'summary'])->middleware('permission:stock.ver');
    Route::get('stock/kit-availability', [StockController::class, 'kitAvailability'])->middleware('permission:stock.ver');
    Route::get('stock/low', [StockController::class, 'low'])->middleware('permission:stock.ver');

    Route::get('movements/initial-entries/template', [MovementController::class, 'downloadInitialEntriesTemplate'])->middleware('permission:stock.ver');
    Route::post('movements/initial-entries/import', [MovementController::class, 'importInitialEntries'])->middleware('permission:movimientos.importar');

    // Registro de operaciones (crean un documento con sus líneas)
    Route::post('movements/entry', [MovementController::class, 'entry'])->middleware(['permission:movimientos.entrada', 'idempotent']);
    Route::post('movements/exit', [MovementController::class, 'exit'])->middleware(['permission:movimientos.salida', 'idempotent']);
    Route::post('movements/transfer', [MovementController::class, 'transfer'])->middleware(['permission:movimientos.transferir', 'idempotent']);
    Route::post('movements/adjustment', [MovementController::class, 'adjustment'])->middleware(['permission:movimientos.ajuste', 'idempotent']);
    Route::post('movements/return', [MovementController::class, 'returnStock'])->middleware(['permission:movimientos.devolucion', 'idempotent']);
    Route::post('movements/write-off', [MovementController::class, 'writeOff'])->middleware(['permission:movimientos.baja', 'idempotent']);
    Route::post('movements/loss', [MovementController::class, 'loss'])->middleware(['permission:movimientos.baja', 'idempotent']);

    // Pendientes de firma. Las rutas de quien recibe no exigen permiso de
    // inventario: el controlador solo entrega lo asignado al propio usuario.
    Route::get('movement-documents/pending-signatures', [PendingSignatureController::class, 'index'])->middleware('permission:stock.ver');
    Route::get('movement-documents/pending-signatures/summary', [PendingSignatureController::class, 'summary']);
    Route::get('movement-documents/assigned-to-me', [PendingSignatureController::class, 'assignedToMe']);
    Route::get('movement-documents/receivers', [PendingSignatureController::class, 'receivers'])->middleware('permission:movimientos.confirmar');
    Route::get('movement-documents/{id}/reception', [PendingSignatureController::class, 'reception'])->whereNumber('id');
    Route::post('movement-documents/{id}/sign-delivery', [PendingSignatureController::class, 'signDelivery'])->middleware('permission:movimientos.confirmar');
    Route::post('movement-documents/{id}/sign-reception', [PendingSignatureController::class, 'signReception']);
    Route::post('movement-documents/{id}/cancel', [PendingSignatureController::class, 'cancel'])->middleware('permission:movimientos.cancelar');

    // Documentos (comprobantes)
    Route::get('movement-documents', [MovementController::class, 'indexDocuments'])->middleware('permission:stock.ver');
    Route::get('movement-documents/{id}', [MovementController::class, 'showDocument'])->middleware('permission:stock.ver');
    Route::get('movement-documents/{id}/pdf', [MovementController::class, 'downloadDocumentPdf'])->middleware('permission:stock.ver');
    Route::delete('movement-documents/{id}/pending', [MovementController::class, 'cancelPendingDocument'])->middleware('permission:movimientos.cancelar');
    Route::post('movement-documents/{id}/confirm', [MovementController::class, 'confirm'])->middleware('permission:movimientos.confirmar');
    Route::post('movement-documents/{id}/send-email', [MovementController::class, 'sendEmail'])->middleware('permission:movimientos.enviar_correo');
    Route::get('movement-documents/{id}/signature/{role}', [MovementController::class, 'showSignature'])->middleware('permission:stock.ver');

    // Listado y detalle de líneas individuales (para reportes)
    Route::get('movements', [MovementController::class, 'index'])->middleware('permission:stock.ver');
    Route::get('movements/{id}', [MovementController::class, 'show'])->middleware('permission:stock.ver');
});
