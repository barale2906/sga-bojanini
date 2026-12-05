<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Las sedes dejan de ser un catálogo exclusivo de activos: una sede agrupa
 * almacenes y activos (1 → N en ambos casos).
 *
 * Solo cambia la estructura; los registros anteriores se asignan a su sede
 * con `php artisan db:seed --class=SiteSeeder`. Por eso `site_id` admite nulo
 * en la base: la obligatoriedad la impone la aplicación.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('asset_sites', 'sites');

        Schema::table('warehouses', function (Blueprint $table) {
            $table->foreignId('site_id')->nullable()->after('code')
                ->constrained('sites')->restrictOnDelete();
        });

        Schema::table('assets', function (Blueprint $table) {
            $table->foreignId('site_id')->nullable()->after('category_id')
                ->comment('Sede a la que pertenece; sigue al sitio vigente y se conserva fuera de las instalaciones')
                ->constrained('sites')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('site_id');
        });

        Schema::table('warehouses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('site_id');
        });

        Schema::rename('sites', 'asset_sites');
    }
};
