<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     * Order matters: Accounting first (chart of accounts), then Inventory
     * (products + stock), then Sales / Purchases (they post journals and
     * move stock), then HR.
     */
    public function run(): void
    {
        foreach ([
            AccountingSeeder::class,
            InventorySeeder::class,
            SalesSeeder::class,
            PurchasesSeeder::class,
            HrSeeder::class,
        ] as $seeder) {
            if (class_exists($seeder)) {
                $this->call($seeder);
            }
        }
    }
}
