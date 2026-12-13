<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * عملة الزبونة داخل السلة: SYP (الافتراضي) أو USD أو AED.
 * الأسعار والمبلغ الكلي والدفعات تُدخل بعملتها وتُحوَّل لليرة وقت الإدخال بسعر صرف السلة، فكل الحسابات تبقى بالليرة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_requests', function (Blueprint $table) {
            $table->string('currency', 3)->default('SYP')->after('pickup_location');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_requests', function (Blueprint $table) {
            $table->dropColumn('currency');
        });
    }
};
