<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deductions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['one_off', 'recurring'])->default('one_off');
            $table->string('reason');
            // المبلغ الشهري المخصوم (للخصم لمرة واحدة = كامل المبلغ).
            $table->decimal('monthly_amount', 15, 2);
            // الحد الأقصى الإجمالي للاسترداد (للخصم لمرة واحدة = المبلغ نفسه؛
            // للمتكرر قد يكون null فيستمر حتى الإلغاء).
            $table->decimal('total_amount', 15, 2)->nullable();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->enum('status', ['active', 'completed', 'cancelled'])->default('active');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deductions');
    }
};
