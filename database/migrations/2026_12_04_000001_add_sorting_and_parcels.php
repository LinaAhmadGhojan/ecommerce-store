<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * الفرز والطرود (WH-01..03 + PRC-07):
 *  - كل قطعة: وصلت / ناقصة / تالفة + خصم من مبلغ الزبونة إن نقصت أو تلفت.
 *  - كل زبونة = طرد برمز QR خاص، وشركة الشحن ورقم البوليصة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_request_items', function (Blueprint $table) {
            $table->bigInteger('sort_deduct_syp')->nullable()->after('sort_status');
            $table->dateTime('sorted_at')->nullable()->after('sort_deduct_syp');
            $table->foreignId('sorted_by')->nullable()->after('sorted_at')->constrained('users')->nullOnDelete();
        });

        Schema::table('purchase_requests', function (Blueprint $table) {
            $table->string('parcel_code', 32)->nullable()->unique()->after('pickup_location');
            $table->dateTime('packed_at')->nullable()->after('parcel_code');
            $table->foreignId('packed_by')->nullable()->after('packed_at')->constrained('users')->nullOnDelete();
            $table->string('carrier', 60)->nullable()->after('packed_by');
            $table->string('waybill', 80)->nullable()->after('carrier');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('packed_by');
            $table->dropUnique(['parcel_code']);
            $table->dropColumn(['parcel_code', 'packed_at', 'carrier', 'waybill']);
        });
        Schema::table('purchase_request_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sorted_by');
            $table->dropColumn(['sort_deduct_syp', 'sorted_at']);
        });
    }
};
