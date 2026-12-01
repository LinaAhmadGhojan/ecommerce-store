<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * صندوق وصلة (10% من ربح كل سلة) + أرشفة السلة بعد ما يرجع راس المال.
 * حركات الصندوق دفتر ثابت: ما بتنعدّل ولا بتنمسح — التصحيح بحركة «موازنة».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fund_entries', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);                 // basket_share | deposit | withdraw | adjust
            $table->bigInteger('amount_syp');           // موجب = دخل، سالب = طلع
            $table->bigInteger('balance_after_syp');
            $table->foreignId('procurement_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('created_at')->useCurrent();
        });

        Schema::table('procurement_batches', function (Blueprint $table) {
            $table->dateTime('archived_at')->nullable()->after('closed_at');
            $table->foreignId('archived_by')->nullable()->after('archived_at')->constrained('users')->nullOnDelete();
            $table->bigInteger('profit_syp')->nullable()->after('archived_by');   // الربح الفعلي وقت الأرشفة
        });
    }

    public function down(): void
    {
        Schema::table('procurement_batches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('archived_by');
            $table->dropColumn(['archived_at', 'profit_syp']);
        });
        Schema::dropIfExists('fund_entries');
    }
};
