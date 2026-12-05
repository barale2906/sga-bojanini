<?php

use App\Modules\Site\Infrastructure\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

/*
| Sedes de la institución: agrupan almacenes y activos.
| Guía de clientes: docs/frontend-sedes.md
*/
Route::middleware(['auth:sanctum', 'user.is_active'])->prefix('v1/sites')->name('sites.')->group(function () {

    // Quien trabaja con almacenes o activos necesita las sedes para elegirlas.
    Route::middleware('permission.any:sedes.ver,almacenes.ver,activos.ver')->group(function () {
        Route::get('/', [SiteController::class, 'index'])->name('index');
        Route::get('{id}', [SiteController::class, 'show'])->whereNumber('id')->name('show');
    });

    Route::post('/', [SiteController::class, 'store'])
        ->middleware('permission:sedes.crear')->name('store');
    Route::put('{id}', [SiteController::class, 'update'])
        ->whereNumber('id')->middleware('permission:sedes.editar')->name('update');
    Route::delete('{id}', [SiteController::class, 'destroy'])
        ->whereNumber('id')->middleware('permission:sedes.eliminar')->name('destroy');
});
