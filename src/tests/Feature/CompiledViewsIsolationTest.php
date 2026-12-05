<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Las pruebas corren con un usuario distinto al del servidor web. Si comparten
 * la carpeta de vistas compiladas, la web no puede actualizar las que dejan las
 * pruebas y responde 500 (touch(): Utime failed) al generar los PDF.
 */
class CompiledViewsIsolationTest extends TestCase
{
    public function test_las_pruebas_no_escriben_en_las_vistas_compiladas_del_servidor_web(): void
    {
        $this->assertStringStartsNotWith(
            storage_path('framework/views'),
            (string) config('view.compiled'),
        );
    }
}
