<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * قرار وصلة: سعر القطعة للزبونة يُدخل بالليرة مباشرة (كما اتُّفق معها)، بلا تحويل.
 * السعر بالدرهم يبقى اختيارياً — تكلفة الشراء من شي إن فقط، لحساب الطلبية والربح.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_request_items', function (Blueprint $table) {
            $table->decimal('price_syp', 15, 2)->nullable()->after('quantity');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_request_items', function (Blueprint $table) {
            $table->dropColumn('price_syp');
        });
    }
};
