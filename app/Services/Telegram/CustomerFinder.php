<?php

namespace App\Services\Telegram;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * البحث عن زبونة بالاسم كما يُكتب في المنشور — يتسامح مع اختلاف الكتابة:
 * أ/إ/آ = ا، ة = ه، ى = ي، بلا تشكيل ولا تطويل، والمسافات الزائدة لا تهم.
 */
class CustomerFinder
{
    public static function normalize(string $name): string
    {
        $s = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $name);   // تشكيل وتطويل
        $s = strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ؤ' => 'و', 'ئ' => 'ي']);
        $s = preg_replace('/\s+/u', ' ', trim($s));

        return mb_strtolower($s);
    }

    /** زبائن يطابق اسمهن الاسم المكتوب (الأحدث نشاطاً أولاً) */
    public function byName(string $name, int $limit = 5): Collection
    {
        $target = self::normalize($name);
        if ($target === '') {
            return collect();
        }

        // المقارنة في القاعدة بعد توحيد الحروف نفسها (أ/إ/آ ← ا، ة ← ه، ى ← ي)، ثم تأكيد كامل هنا
        $sqlName = "LOWER(TRIM(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(name,'أ','ا'),'إ','ا'),'آ','ا'),'ة','ه'),'ى','ي'),'ؤ','و'),'ئ','ي'),'  ',' ')))";

        return User::query()
            ->whereHas('role', fn ($r) => $r->where('name', 'customer'))
            ->whereRaw("{$sqlName} = ?", [$target])
            ->orderByDesc('updated_at')
            ->limit(50)
            ->get(['id', 'name', 'phone', 'updated_at'])
            ->filter(fn (User $u) => self::normalize($u->name) === $target)
            ->take($limit)
            ->values();
    }
}
