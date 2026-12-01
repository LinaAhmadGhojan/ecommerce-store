<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * طريقة عمل وصلة الفعلية: مبلغ واحد متفق عليه لكل قطع الزبونة («السعر 122 الف»)، ومكان الاستلام.
 *  - agreed_total_syp: إن وُجد فهو المطلوب من الزبونة، بدل مجموع أسعار القطع (القطع تصبح بلا سعر منفرد).
 *  - pickup_location: مكان الاستلام (انخل، دمشق، مكتب وصلة…).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_requests', function (Blueprint $table) {
            $table->decimal('agreed_total_syp', 15, 2)->nullable()->after('final_price_syp');
            $table->string('pickup_location', 160)->nullable()->after('agreed_total_syp');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_requests', function (Blueprint $table) {
            $table->dropColumn(['agreed_total_syp', 'pickup_location']);
        });
    }
};
