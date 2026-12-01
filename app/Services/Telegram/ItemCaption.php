<?php

namespace App\Services\Telegram;

/**
 * يفهم تعليق الصورة كما تكتبه الموظفة بسرعة — السعر بالليرة (كما اتُّفق مع الزبونة):
 *
 *   «8000»                 → 8,000 ل.س
 *   «8,000 M»              → مقاس M
 *   «12000 38 ×2»          → مقاس 38، كمية 2
 *   «٨٠٠٠ L فستان أسود»    → أرقام عربية مقبولة، والكلمات الباقية وصف
 *   «8000 M د50»           → تكلفة شي إن 50 درهم (اختياري)
 */
class ItemCaption
{
    /** @return array{price_syp: int, quantity: int, size: ?string, price_aed: ?float, product_name: ?string}|null */
    public static function parse(?string $text): ?array
    {
        $text = trim(strtr((string) $text, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', '٬' => ',', '،' => ' ',
        ]));

        // السعر أولاً: 8000 أو 8,000 أو 8.000 (فواصل آلاف)، مع «ل.س/ليرة» اختيارية
        if ($text === '' || ! preg_match('/^(\d{1,3}(?:[,.]\d{3})+|\d+)\s*(?:ل\.?\s?س|ليرة|syp)?(.*)$/iu', $text, $m)) {
            return null;
        }

        $price = (int) preg_replace('/\D/', '', $m[1]);
        if ($price <= 0) {
            return null;
        }
        $rest = ' '.trim($m[2]).' ';

        $aed = null;
        if (preg_match('/\s(?:د|درهم|aed)\s?(\d+(?:\.\d{1,2})?)\s/iu', $rest, $a) || preg_match('/\s(\d+(?:\.\d{1,2})?)\s?(?:د|درهم|aed)\s/iu', $rest, $a)) {
            $aed = (float) $a[1];
            $rest = str_replace($a[0], ' ', $rest);
        }

        $quantity = 1;
        if (preg_match('/\s(?:[x×*]\s*(\d{1,3})|(\d{1,3})\s*(?:قطع|حبات|pcs))\s/iu', $rest, $q)) {
            $quantity = max(1, (int) ($q[1] ?: $q[2]));
            $rest = str_replace($q[0], ' ', $rest);
        }

        $size = null;
        if (preg_match('/\s(XXS|XS|S|M|L|XL|XXL|XXXL|[2-6]XL|\d{2}(?:\/\d{2})?)\s/iu', $rest, $s)) {
            $size = strtoupper($s[1]);
            $rest = str_replace($s[0], ' ', $rest);
        }

        $name = trim(preg_replace('/\s+/u', ' ', $rest));

        return [
            'price_syp' => $price,
            'quantity' => $quantity,
            'size' => $size,
            'price_aed' => $aed,
            'product_name' => $name !== '' ? mb_substr($name, 0, 120) : null,
        ];
    }
}
