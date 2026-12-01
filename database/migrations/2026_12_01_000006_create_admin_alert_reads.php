<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** قراءة الإشعار لكل موظفة على حدة — قراءة واحدة لا تُخفي الإشعار عن البقية. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_alert_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_alert_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_at')->useCurrent();
            $table->unique(['admin_alert_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_alert_reads');
    }
};
