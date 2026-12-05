<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payrolls', function (Blueprint $table) {
            $table->decimal('advance_repayment', 15, 2)->default(0)->after('gosi_employer');
            $table->decimal('deductions_total', 15, 2)->default(0)->after('advance_repayment');
            $table->decimal('eosb_amount', 15, 2)->default(0)->after('deductions_total');
        });
    }

    public function down(): void
    {
        Schema::table('payrolls', function (Blueprint $table) {
            $table->dropColumn(['advance_repayment', 'deductions_total', 'eosb_amount']);
        });
    }
};
