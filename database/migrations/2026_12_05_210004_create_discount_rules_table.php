<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discount_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // customer_percent: خصم % لعميل محدد | price_list_percent: خصم % لقائمة أسعار
            // quantity_tier: خصم % عند بلوغ كمية معينة من منتج (أو كل المنتجات)
            $table->enum('type', ['customer_percent', 'price_list_percent', 'quantity_tier']);
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('price_list_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->integer('min_quantity')->nullable();
            $table->decimal('percent', 5, 2);
            $table->integer('priority')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discount_rules');
    }
};
