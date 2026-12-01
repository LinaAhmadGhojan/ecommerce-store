<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** سعر طلبية شي إن الفعلي (بالدرهم) يُدخل عند التسكير — بديل عن جمع تكلفة كل قطعة. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procurement_batches', function (Blueprint $table) {
            $table->decimal('shein_total_aed', 12, 2)->nullable()->after('total_aed');
        });
    }

    public function down(): void
    {
        Schema::table('procurement_batches', function (Blueprint $table) {
            $table->dropColumn('shein_total_aed');
        });
    }
};
