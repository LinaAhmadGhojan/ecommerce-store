<?php

namespace App\Services\Telegram;

/**
 * يفهم منشور الطلب كما يكتبه فريق وصلة في القناة (تحت صورة أو مجموعة صور):
 *
 *   الاسم وعد المطلق
 *   الهاتف 0933123456          (اختياري)
 *   السعر ١٢٢ الف              ← المبلغ الكلي لكل القطع
 *   الرعبون 50 الف             ← دفعة تُسجَّل (شام كاش إن ذُكر، وإلا نقداً)
 *   الباقي                     ← يُحسب تلقائياً (يُتجاهل)
 *   مكان الاستلام انخل
 *
 * التسميات مرنة (عربون/رعبون/دفعة، السعر/المجموع/الإجمالي…)، والنقطتان اختياريتان.
 */
class OrderPost
{
    private const LABELS = [
        'name' => ['الاسم', 'اسم الزبونة', 'الزبونة', 'اسم'],
        'phone' => ['الهاتف', 'الرقم', 'رقم الهاتف', 'رقم', 'موبايل', 'جوال', 'تلفون', 'التلفون'],
        'total' => ['السعر', 'المجموع', 'الإجمالي', 'الاجمالي', 'المبلغ', 'الحساب', 'السعر الكلي'],
        'deposit' => ['العربون', 'عربون', 'الرعبون', 'رعبون', 'الدفعة', 'دفعة', 'المدفوع', 'دفعت'],
        'balance' => ['الباقي', 'المتبقي', 'باقي'],
        'pickup' => ['مكان الاستلام', 'الاستلام', 'التسليم', 'مكان التسليم', 'العنوان', 'المنطقة', 'المكان'],
        'method' => ['طريقة الدفع', 'الدفع'],
    ];

    /**
     * @return array{name: string, phone: ?string, total_syp: ?int, deposit_syp: ?int, deposit_method: string, pickup: ?string, note: ?string}|null
     *         null إن لم يكن منشور طلب (لا يوجد «الاسم»)
     */
    public static function parse(?string $text): ?array
    {
        $text = self::digits((string) $text);
        $found = [];
        $other = [];
        $method = null;

        foreach (preg_split('/\R/u', $text) as $line) {
            $line = trim($line, " \t-•*:");
            if ($line === '') {
                continue;
            }
            [$key, $value] = self::match($line);
            if ($key === null) {
                $other[] = $line;

                continue;
            }
            if ($key === 'method') {
                $method = $value;

                continue;
            }
            $found[$key] ??= $value;
        }

        $name = trim((string) ($found['name'] ?? ''));
        if ($name === '') {
            return null;
        }

        $depositRaw = (string) ($found['deposit'] ?? '');
        $isSham = preg_match('/شام|sham/iu', $depositRaw.' '.$method) === 1;

        $phone = isset($found['phone']) ? preg_replace('/\D+/', '', $found['phone']) : null;

        return [
            'name' => mb_substr($name, 0, 120),
            'phone' => $phone && strlen($phone) >= 7 ? $phone : null,
            'total_syp' => self::amount($found['total'] ?? null),
            'deposit_syp' => self::amount($depositRaw),
            'deposit_method' => $isSham ? 'sham_cash' : 'cash',
            'pickup' => isset($found['pickup']) && trim($found['pickup']) !== '' ? mb_substr(trim($found['pickup']), 0, 160) : null,
            'note' => $other ? mb_substr(implode(' · ', $other), 0, 500) : null,
        ];
    }

    /** «122 الف» ← 122000، «1.5 مليون» ← 1500000، «122,000» ← 122000، «١٢٢٠٠٠» ← 122000 */
    public static function amount(?string $v): ?int
    {
        $v = trim(self::digits((string) $v));
        if ($v === '' || ! preg_match('/(\d+(?:[.,]\d+)*)/u', $v, $m)) {
            return null;
        }

        $raw = $m[1];
        $mult = 1;
        if (preg_match('/مليون|m\b/iu', $v)) {
            $mult = 1_000_000;
        } elseif (preg_match('/ال?[فأ]ل?ف|الف|ألف|آلاف|k\b/iu', $v)) {
            $mult = 1000;
        }

        // مع مضاعف: الفاصلة/النقطة كسر عشري (1.5 مليون). بدونه: فواصل آلاف (122,000)
        $number = $mult > 1
            ? (float) str_replace(',', '.', $raw)
            : (float) preg_replace('/[.,]/', '', $raw);

        // رقم صغير بلا «الف» (العربون ١٠٠) = بالألوف — ما في مبلغ زبونة أقل من ألف ليرة
        if ($mult === 1 && $number > 0 && $number < 1000) {
            $mult = 1000;
        }

        $amount = (int) round($number * $mult);

        return $amount > 0 ? $amount : null;
    }

    private static function match(string $line): array
    {
        foreach (self::LABELS as $key => $labels) {
            // الأطول أولاً حتى «مكان الاستلام» يغلب «الاستلام»
            usort($labels, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
            foreach ($labels as $label) {
                if (preg_match('/^'.preg_quote($label, '/').'(?:\s*[:：\-=]\s*|\s+|$)(.*)$/u', $line, $m)) {
                    return [$key, trim($m[1])];
                }
            }
        }

        return [null, null];
    }

    private static function digits(string $s): string
    {
        return strtr($s, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', '٬' => ',']);
    }
}
