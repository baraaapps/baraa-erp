<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v1.3 — مرتجعات المشتريات (إشعارات مدينة).
 * مستند المرتجع نفسه هو الإشعار المدين: رقم PR-YYYY-NNNN، تاريخ،
 * مرتبط بفاتورة المورد الأصلية، بسطوره وضريبته وإجمالياته.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_returns', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('supplier_bill_id')->constrained('supplier_bills');
            $table->foreignId('supplier_id')->constrained('suppliers');
            $table->date('date');
            $table->decimal('subtotal', 15, 2);
            $table->decimal('vat_amount', 15, 2);
            $table->decimal('total', 15, 2);
            $table->string('status')->default('posted');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_returns');
    }
};
