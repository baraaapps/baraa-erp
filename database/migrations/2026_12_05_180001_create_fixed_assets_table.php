<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixed_assets', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->enum('category', ['vehicles', 'equipment', 'furniture', 'computers', 'other'])->default('equipment');
            $table->date('purchase_date');
            $table->decimal('purchase_cost', 15, 2);
            $table->unsignedInteger('useful_life_months');
            $table->decimal('residual_value', 15, 2)->default(0);
            $table->string('location')->nullable();
            $table->enum('status', ['in_use', 'disposed'])->default('in_use');
            // حساب الأصل الثابت في دليل الحسابات (1050 معدات، 1051 مركبات،
            // 1052 أجهزة حاسوب، 1053 أثاث) — يُحدَّد من الفئة عند الإنشاء.
            $table->string('account_code', 10)->default('1050');
            $table->date('disposed_at')->nullable();
            $table->decimal('disposal_price', 15, 2)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixed_assets');
    }
};
