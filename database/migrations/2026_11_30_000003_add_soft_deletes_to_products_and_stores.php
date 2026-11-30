<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D1.2 — الحذف الناعم للمنتجات والمتاجر.
 *
 * زر «حذف» في اللوحة يضع تاريخاً في deleted_at فيختفي المنتج/المتجر من الموقع واللوحة،
 * لكن الصف يبقى حتى تبقى الطلبات القديمة والسجل المالي كاملة (ولا يصطدم بحماية RESTRICT).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['products', 'stores'] as $table) {
            if (! Schema::hasColumn($table, 'deleted_at')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->softDeletes()->index();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['products', 'stores'] as $table) {
            if (Schema::hasColumn($table, 'deleted_at')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropIndex(['deleted_at']);
                    $t->dropSoftDeletes();
                });
            }
        }
    }
};
