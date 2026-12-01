<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * المسوّقات وعمولاتهن (SRS 4.7):
 *  - marketers: المسوّقة، كودها، ونسبتها (5% افتراضياً).
 *  - users.marketer_id: الزبونة تُربط بمسوّقة مرة واحدة.
 *  - commission_entries: سجل لا يُحذف — كل عمولة وكل سحب وكل تصحيح قيد مستقل.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone', 30)->nullable()->unique();
            $table->string('code', 30)->unique();                     // كود الإحالة: تكتبه الزبونة أو يختاره الفريق
            $table->decimal('commission_percent', 5, 2)->default(5);
            $table->boolean('is_active')->default(true);
            $table->string('notes', 500)->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('marketer_id')->nullable()->after('role_id')->constrained('marketers')->restrictOnDelete();
        });

        Schema::create('commission_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marketer_id')->constrained()->restrictOnDelete();
            $table->string('kind', 20);                                 // commission | payout | adjustment
            $table->string('status', 20);                               // commission: pending|available|cancelled · payout/adjustment: posted
            $table->decimal('amount_syp', 15, 2);                       // موجب = لها، سالب = سحب/خصم
            $table->decimal('base_syp', 15, 2)->nullable();             // قيمة الطلب التي حُسبت منها العمولة
            $table->decimal('percent', 5, 2)->nullable();
            $table->string('source_type', 20)->nullable();              // links | store
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('customer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('method', 20)->nullable();                   // للسحب: cash | sham_cash
            $table->string('reference', 120)->nullable();               // رقم عملية شام كاش…
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('available_at')->nullable();
            $table->timestamps();

            // عمولة واحدة فقط لكل طلب
            $table->unique(['kind', 'source_type', 'source_id'], 'commission_once_per_order');
            $table->index(['marketer_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_entries');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('marketer_id');
        });
        Schema::dropIfExists('marketers');
    }
};
