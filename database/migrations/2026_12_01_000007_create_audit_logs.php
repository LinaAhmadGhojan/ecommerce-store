<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * سجل النشاط (D9): من فعل ماذا ومتى في لوحة الإدارة. لا يُعدَّل ولا يُحذف من اللوحة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 80);                 // اسم المسار: api.v1.admin.baskets.close
            $table->string('subject_type', 40)->nullable(); // basket | order | payment | marketer | staff | customer | setting
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('details')->nullable();          // المُرسَل بعد حذف كلمات المرور والملفات
            $table->unsignedSmallInteger('status');       // رمز الرد: 200/201 نجاح، 422 رُفض
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id']);
            $table->index(['user_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
