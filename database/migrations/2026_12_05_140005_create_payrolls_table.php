<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payrolls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('month'); // YYYY-MM
            $table->decimal('basic_salary', 15, 2);
            $table->decimal('allowances', 15, 2);
            $table->decimal('gross', 15, 2);
            $table->decimal('gosi_employee', 15, 2);
            $table->decimal('gosi_employer', 15, 2);
            $table->decimal('net', 15, 2);
            $table->enum('status', ['draft', 'paid'])->default('draft');
            $table->timestamps();

            $table->unique(['employee_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payrolls');
    }
};
