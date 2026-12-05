<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('end_of_service_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('settlement_date');
            $table->integer('service_days');
            $table->decimal('service_years', 8, 4);
            $table->decimal('last_wage', 15, 2);
            $table->decimal('amount', 15, 2);
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('payroll_id')->nullable()->constrained()->nullOnDelete();
            $table->string('notes')->nullable();
            $table->timestamps();

            // موظف واحد = تسوية واحدة (منع التسوية المزدوجة على مستوى قاعدة البيانات).
            $table->unique('employee_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('end_of_service_settlements');
    }
};
