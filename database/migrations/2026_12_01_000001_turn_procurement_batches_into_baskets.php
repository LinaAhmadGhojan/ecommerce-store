<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * D4.1 — السلة (procurement_batches) تصير وحدة العمل الكاملة:
 * تاريخان، سعر صرف مثبّت، كراتين، تسكير، مرحلة وموعد متوقع.
 * + مراحل الشحن القابلة للضبط وسجل أحداثها
 * + حقول القطعة: صورة، مقاس، لون، سعر بالدرهم، نصيب الشحن، نوع (قطعة/إكسسوار)، حالة الفرز.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procurement_batches', function (Blueprint $table) {
            $table->date('starts_at')->nullable()->after('status');
            $table->date('ends_at')->nullable()->after('starts_at');
            $table->decimal('exchange_rate', 12, 4)->nullable()->after('ends_at');      // ليرة لكل درهم، مثبّت للسلة
            $table->decimal('carton_fee_aed', 10, 2)->default(165)->after('exchange_rate');
            $table->unsignedSmallInteger('cartons_count')->nullable()->after('carton_fee_aed'); // يُدخل يدوياً
            $table->decimal('product_fee_syp', 12, 2)->nullable()->after('cartons_count');   // رسم وصلة للقطعة
            $table->decimal('accessory_fee_syp', 12, 2)->nullable()->after('product_fee_syp');
            $table->timestamp('closed_at')->nullable()->after('purchased_at');
            $table->foreignId('closed_by')->nullable()->after('closed_at')->constrained('users')->nullOnDelete();
            $table->string('stage', 40)->nullable()->after('closed_by');                     // مفتاح آخر مرحلة
            $table->timestamp('stage_at')->nullable()->after('stage');
            $table->date('eta_from')->nullable()->after('stage_at');
            $table->date('eta_to')->nullable()->after('eta_from');
            $table->string('eta_note')->nullable()->after('eta_to');                          // سبب تثبيت الموعد يدوياً
            $table->foreignId('created_by')->nullable()->after('eta_note')->constrained('users')->nullOnDelete();
            $table->index(['status', 'ends_at']);
        });

        Schema::table('purchase_request_items', function (Blueprint $table) {
            $table->string('image_path')->nullable()->after('product_name');
            $table->string('size', 40)->nullable()->after('image_path');
            $table->string('color', 40)->nullable()->after('size');
            $table->string('kind', 20)->default('product')->after('color');                 // product | accessory
            $table->decimal('price_aed', 10, 2)->nullable()->after('quantity');             // سعر القطعة الواحدة
            $table->decimal('shipping_share_aed', 10, 4)->nullable()->after('price_aed');   // نصيب القطعة الواحدة
            $table->string('sort_status', 20)->default('pending')->after('final_price_syp'); // pending | found | missing
        });

        Schema::create('shipment_stages', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('name');
            $table->string('message_template', 500);
            $table->unsignedSmallInteger('default_days')->default(0); // المدة المتوقعة حتى المرحلة التالية
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('stage_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procurement_batch_id')->constrained()->restrictOnDelete();
            $table->foreignId('shipment_stage_id')->constrained()->restrictOnDelete();
            $table->timestamp('happened_at');
            $table->string('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('notified_count')->default(0);
            $table->timestamps();
            $table->index(['procurement_batch_id', 'happened_at']);
        });

        $now = now();
        DB::table('shipment_stages')->insert(array_map(fn ($s) => $s + ['is_active' => true, 'created_at' => $now, 'updated_at' => $now], [
            ['key' => 'ordered', 'name' => 'تم الطلب من شي إن', 'message_template' => 'طلبك صار عند شي إن 🛍️ الموعد المتوقع: {eta}. الباقي عليكِ: {balance}.', 'default_days' => 5, 'sort' => 1],
            ['key' => 'uae_warehouse', 'name' => 'وصلت مستودع الإمارات', 'message_template' => 'بضاعتك وصلت لمستودعنا بالإمارات 📦 الموعد المتوقع: {eta}.', 'default_days' => 2, 'sort' => 2],
            ['key' => 'left_uae', 'name' => 'خرجت من الإمارات', 'message_template' => 'طلبك بالطريق لسوريا ✈️ الموعد المتوقع: {eta}.', 'default_days' => 7, 'sort' => 3],
            ['key' => 'arrived_syria', 'name' => 'وصلت سوريا', 'message_template' => 'وصلت شحنتك لسوريا 🇸🇾 الموعد المتوقع: {eta}.', 'default_days' => 1, 'sort' => 4],
            ['key' => 'sorting', 'name' => 'بدء الفرز', 'message_template' => 'عم نجهّز طلبك ✨ الموعد المتوقع: {eta}.', 'default_days' => 2, 'sort' => 5],
            ['key' => 'ready', 'name' => 'جاهزة للتسليم / شُحنت مع شركة الشحن', 'message_template' => 'طلبك جاهز 🎉 الباقي عليكِ: {balance}.', 'default_days' => 2, 'sort' => 6],
        ]));
    }

    public function down(): void
    {
        Schema::dropIfExists('stage_events');
        Schema::dropIfExists('shipment_stages');

        Schema::table('purchase_request_items', function (Blueprint $table) {
            $table->dropColumn(['image_path', 'size', 'color', 'kind', 'price_aed', 'shipping_share_aed', 'sort_status']);
        });

        Schema::table('procurement_batches', function (Blueprint $table) {
            $table->dropIndex(['status', 'ends_at']);
            $table->dropConstrainedForeignId('closed_by');
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn([
                'starts_at', 'ends_at', 'exchange_rate', 'carton_fee_aed', 'cartons_count',
                'product_fee_syp', 'accessory_fee_syp', 'closed_at', 'stage', 'stage_at',
                'eta_from', 'eta_to', 'eta_note',
            ]);
        });
    }
};
