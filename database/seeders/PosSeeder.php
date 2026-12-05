<?php

namespace Database\Seeders;

use App\Services\PosService;
use Illuminate\Database\Seeder;

class PosSeeder extends Seeder
{
    public function run(): void
    {
        // عميل الكاشير الافتراضي لمبيعات نقاط البيع بلا اسم.
        app(PosService::class)->walkInCustomer();
    }
}
