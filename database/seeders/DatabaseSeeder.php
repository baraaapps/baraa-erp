<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     * Order matters: Roles & users first (v1.1), then Accounting (chart of
     * accounts), then Inventory (products + stock), then Sales / Purchases
     * (they post journals and move stock), then HR.
     */
    public function run(): void
    {
        foreach ([
            RolesPermissionsSeeder::class,
            ApiTokenSeeder::class,
            AccountingSeeder::class,
            InventorySeeder::class,
            SalesSeeder::class,
            PosSeeder::class,
            PurchasesSeeder::class,
            ReturnsSeeder::class,
            HrSeeder::class,
            HrFinanceSeeder::class,
            AssetsSeeder::class,
            InstallmentsSeeder::class,
            PricingSeeder::class,
        ] as $seeder) {
            if (class_exists($seeder)) {
                $this->call($seeder);
            }
        }
    }
}
