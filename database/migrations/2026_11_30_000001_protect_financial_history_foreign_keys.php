<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D1.2 — حماية السجل المالي وسجل الطلبات من الحذف المتسلسل.
 *
 * قبل: حذف دور أو زبونة أو متجر أو طلب كان يحذف معه طلبات ودفعات وسجلات مالية (CASCADE).
 * بعد: قاعدة البيانات ترفض الحذف (RESTRICT) طالما يوجد تاريخ مرتبط؛ الإيقاف/الإغلاق بدل الحذف.
 *
 * العلاقات غير المالية (السلة، المفضلة، المتابعات، أجهزة الإشعارات...) تبقى CASCADE عن قصد.
 */
return new class extends Migration
{
    /** [الجدول, العمود, الجدول المرجعي] */
    private array $keys = [
        ['users', 'role_id', 'roles'],
        ['orders', 'user_id', 'users'],
        ['orders', 'vendor_id', 'stores'],
        ['products', 'vendor_id', 'stores'],
        ['stores', 'owner_id', 'users'],
        ['order_items', 'order_id', 'orders'],
        ['payments', 'order_id', 'orders'],
        ['delivery_events', 'order_id', 'orders'],
        ['return_exchange_requests', 'order_id', 'orders'],
        ['return_exchange_requests', 'user_id', 'users'],
        ['purchase_requests', 'customer_id', 'users'],
        ['purchase_request_payments', 'purchase_request_id', 'purchase_requests'],
        ['store_credit_transactions', 'user_id', 'users'],
    ];

    public function up(): void
    {
        $this->rebuild('restrict');
    }

    public function down(): void
    {
        $this->rebuild('cascade');
    }

    private function rebuild(string $onDelete): void
    {
        // SQLite لا يدعم تعديل المفاتيح الأجنبية؛ الإنتاج والتطوير والاختبار على MySQL.
        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        foreach ($this->keys as [$table, $column, $references]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            Schema::table($table, function (Blueprint $t) use ($column) {
                $t->dropForeign([$column]);
            });

            Schema::table($table, function (Blueprint $t) use ($column, $references, $onDelete) {
                $t->foreign($column)->references('id')->on($references)->onDelete($onDelete);
            });
        }
    }
};
