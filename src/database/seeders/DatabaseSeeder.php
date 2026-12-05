<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            CatalogSeeder::class,
            CostCenterSeeder::class,
            SiteSeeder::class,
            WarehouseSeeder::class,
            PurchasingSeeder::class,
            AssetSeeder::class,
            //MonitoringSeeder::class,
        ]);
    }
}
