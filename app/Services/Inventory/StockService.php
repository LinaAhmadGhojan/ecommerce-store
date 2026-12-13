<?php

namespace App\Services\Inventory;

use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * مخزون المتجر المحلي: بينخصم وقت الطلب وبيرجع إذا انلغى الطلب أو رجع.
 * لازم ينادى جوّا DB::transaction — القفل (lockForUpdate) بيمنع طلبين يشتروا آخر قطعة سوا.
 */
class StockService
{
    /**
     * المقاس/اللون يلي رح ينخصم منه سطر السلة.
     * بلا variant: إذا للمنتج نسخة وحدة منستعملها، إذا ما إله نسخ ما في مخزون نتتبعه (null).
     */
    public function variantIdFor(CartItem $item): ?int
    {
        if ($item->product_variant_id) {
            return (int) $item->product_variant_id;
        }

        $ids = ProductVariant::where('product_id', $item->product_id)->pluck('id');
        if ($ids->count() > 1) {
            throw ValidationException::withMessages([
                'stock' => 'اختاري اللون والمقاس لـ «'.($item->product?->name ?? 'منتج').'» قبل تأكيد الطلب.',
            ]);
        }

        return $ids->first();
    }

    /**
     * بيتأكد إنه الكمية موجودة لكل السلة وبيخصمها. إذا في شي ناقص ما بينخصم ولا شي.
     *
     * @param  Collection<int, CartItem>  $cartItems
     * @return array<int, int|null> رقم سطر السلة ← رقم الـ variant يلي انخصم منه (null = بلا تتبع)
     */
    public function reserve(Collection $cartItems): array
    {
        $variantFor = [];
        $need = [];
        foreach ($cartItems as $item) {
            $variantId = $this->variantIdFor($item);
            $variantFor[$item->id] = $variantId;
            if ($variantId !== null) {
                $need[$variantId] = ($need[$variantId] ?? 0) + (int) $item->quantity;
            }
        }

        if ($need === []) {
            return $variantFor;
        }

        $variants = ProductVariant::with('product:id,name')
            ->whereIn('id', array_keys($need))
            ->orderBy('id')                 // نفس ترتيب القفل دايماً — بلا deadlock
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $short = [];
        foreach ($need as $variantId => $qty) {
            $available = (int) ($variants[$variantId]->stock_qty ?? 0);
            if ($available < $qty) {
                $v = $variants[$variantId] ?? null;
                $name = ($v?->product?->name ?? 'منتج').($v?->option_value ? ' ('.$v->option_value.')' : '');
                $short[] = $available <= 0
                    ? "«{$name}» خلص من المخزون."
                    : "«{$name}»: متوفر {$available} بس، وبالسلة {$qty}.";
            }
        }
        if ($short !== []) {
            // رسالة وحدة فيها كل القطع الناقصة (صفحة الدفع بتعرض message كما هي)
            throw ValidationException::withMessages(['stock' => implode(' ', $short)]);
        }

        foreach ($need as $variantId => $qty) {
            ProductVariant::whereKey($variantId)->decrement('stock_qty', $qty);
        }

        return $variantFor;
    }

    /** بيرجّع للمخزون كل سطر انخصم لهالطلب، مرة وحدة بس. */
    public function release(Order $order): int
    {
        $lines = OrderItem::where('order_id', $order->id)
            ->where('stock_reserved', true)
            ->whereNotNull('product_variant_id')
            ->lockForUpdate()
            ->get();

        foreach ($lines as $line) {
            ProductVariant::whereKey($line->product_variant_id)->increment('stock_qty', (int) $line->quantity);
            $line->forceFill(['stock_reserved' => false])->saveQuietly();
        }

        return $lines->count();
    }
}
