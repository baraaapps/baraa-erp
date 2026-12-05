<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installment_plans', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique(); // IP-YYYY-NNNN
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->decimal('total_amount', 15, 2); // المبلغ المموَّل = المتبقي − الدفعة الأولى
            $table->decimal('down_payment', 15, 2)->default(0); // دفعة أولى تُسدَّد فور إنشاء الخطة
            $table->unsignedInteger('installments_count');
            $table->date('first_due_date');
            $table->enum('status', ['active', 'completed'])->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installment_plans');
    }
};
