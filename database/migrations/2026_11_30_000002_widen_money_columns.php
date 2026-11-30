<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * D1.2 — توسيع أعمدة المبالغ.
 *
 * قبل: decimal(10,2) = أقصى قيمة 99,999,999.99 — طلب أو سلة بالليرة السورية قد يتجاوزها.
 * بعد: decimal(15,2) = حتى 9,999,999,999,999.99. لا يتغير أي رقم مخزّن، ولا يتغير الكود.
 *
 * يحافظ الترحيل على قابلية العمود للفراغ (NULL) وعلى قيمته الافتراضية كما هي.
 */
return new class extends Migration
{
    private array $columns = [
        'orders' => ['subtotal', 'shipping_cost', 'tax_amount', 'discount_amount', 'wallet_amount', 'total'],
        'order_items' => ['unit_price', 'line_total'],
        'payments' => ['amount'],
        'products' => ['price', 'sale_price'],
        'product_variants' => ['price', 'sale_price'],
        'purchase_requests' => ['estimated_price', 'final_price'],
        'purchase_request_items' => ['source_price', 'service_fee', 'shipping_fee', 'final_price'],
        'return_exchange_requests' => ['refund_amount'],
        'cart_items' => ['price_snapshot'],
        'coupons' => ['value', 'min_subtotal', 'max_discount'],
        'stores' => ['delivery_fee'],
    ];

    public function up(): void
    {
        $this->resize(15);
    }

    public function down(): void
    {
        $this->resize(10);
    }

    private function resize(int $precision): void
    {
        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        $database = Schema::getConnection()->getDatabaseName();

        foreach ($this->columns as $table => $columns) {
            foreach ($columns as $column) {
                $info = DB::selectOne(
                    'SELECT IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                    [$database, $table, $column]
                );

                if (! $info) {
                    continue; // عمود غير موجود في هذه النسخة من القاعدة
                }

                $nullable = $info->IS_NULLABLE === 'YES';
                $null = $nullable ? 'NULL' : 'NOT NULL';

                // MariaDB تُرجع القيمة الافتراضية الفارغة كنص 'NULL'، و MySQL تُرجعها null.
                $rawDefault = $info->COLUMN_DEFAULT;
                $hasDefault = $rawDefault !== null && strtoupper((string) $rawDefault) !== 'NULL';

                $default = $hasDefault
                    ? ' DEFAULT ' . DB::getPdo()->quote(trim((string) $rawDefault, "'"))
                    : ($nullable ? ' DEFAULT NULL' : '');

                DB::statement("ALTER TABLE `{$table}` MODIFY `{$column}` DECIMAL({$precision},2) {$null}{$default}");
            }
        }
    }
};
