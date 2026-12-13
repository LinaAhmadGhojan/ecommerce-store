<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هل انخصمت كمية هالسطر من المخزون؟ بيمنع الإرجاع مرتين (مرتجع ← ملغي)،
 * والطلبات القديمة (قبل الحجز) بتضل false فما بيرجع لها شي.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->boolean('stock_reserved')->default(false)->after('quantity');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('stock_reserved');
        });
    }
};
