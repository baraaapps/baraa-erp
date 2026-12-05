<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('installment_plan_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sequence'); // 1..N
            $table->date('due_date');
            $table->decimal('amount', 15, 2);
            // الحالة المخزَّنة: pending | paid فقط؛ «متأخرة» حالة محسوبة عند
            // القراءة (due_date < اليوم ولم تُدفع) — لا حاجة لأي cron.
            $table->enum('status', ['pending', 'paid'])->default('pending');
            $table->date('paid_date')->nullable();
            $table->foreignId('invoice_payment_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['installment_plan_id', 'sequence']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installments');
    }
};
