<?php

namespace App\Services\Baskets;

use App\Models\FundEntry;
use App\Models\ProcurementBatch;
use App\Models\PurchaseRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * صندوق وصلة + أرشفة السلال.
 *
 * الأرشفة = السلة خلصت ورجع راس المال: منحسب الربح الفعلي
 * (يلي انقبض من الزبائن − تكلفة شي إن والكراتين بالليرة) ومنقترح 10% منه للصندوق.
 * الحصة ما بتنحط إلا بعد تأكيد المديرة.
 */
class FundService
{
    public function __construct(private BasketCalculator $calculator) {}

    public function percent(): int
    {
        return (int) config('panel.fund_percent', 10);
    }

    public function balance(): int
    {
        return (int) (FundEntry::latest('id')->value('balance_after_syp') ?? 0);
    }

    /** ملخص الأرشفة قبل التأكيد */
    public function archivePreview(ProcurementBatch $basket): array
    {
        $calc = $this->calculator->calculate($basket->fresh());
        $s = $calc['summary'];

        $owing = $basket->purchaseRequests()->with('customer')->get()
            ->filter(fn (PurchaseRequest $pr) => ($calc['customers'][$pr->id]['balance_syp'] ?? 0) > 0)
            ->map(fn (PurchaseRequest $pr) => ['name' => $pr->customer?->name ?? '—', 'balance' => $calc['customers'][$pr->id]['balance_syp']])
            ->values()->all();

        $profit = $s['paid_syp'] - $s['cost_syp'];

        return [
            'collected_syp' => $s['paid_syp'],
            'cost_syp' => $s['cost_syp'],
            'cost_known' => $s['shein_total_aed'] !== null || $s['cost_complete'],
            'profit_syp' => $profit,
            'share_syp' => $profit > 0 ? (int) round($profit * $this->percent() / 100) : 0,
            'owing' => $owing,
            'balance_syp' => $s['balance_syp'],
        ];
    }

    public function archive(ProcurementBatch $basket, User $by): array
    {
        if ($basket->isOpen()) {
            throw ValidationException::withMessages(['basket' => 'سكّري السلة أولاً قبل الأرشفة.']);
        }
        if ($basket->archived_at) {
            throw ValidationException::withMessages(['basket' => 'السلة مؤرشفة من قبل.']);
        }

        $preview = $this->archivePreview($basket);
        $basket->forceFill(['archived_at' => now(), 'archived_by' => $by->id, 'profit_syp' => $preview['profit_syp']])->save();

        return $preview;
    }

    /** حصة السلة بالصندوق (بعد تأكيد المديرة) — مرة وحدة لكل سلة */
    public function addBasketShare(ProcurementBatch $basket, int $amount, User $by): FundEntry
    {
        if (FundEntry::where('type', FundEntry::TYPE_BASKET_SHARE)->where('procurement_batch_id', $basket->id)->exists()) {
            throw ValidationException::withMessages(['fund' => 'حصة هالسلة انحطّت بالصندوق من قبل.']);
        }

        return $this->record(FundEntry::TYPE_BASKET_SHARE, $amount, "{$this->percent()}% من ربح {$basket->title}", $by, $basket->id);
    }

    public function deposit(int $amount, ?string $note, User $by): FundEntry
    {
        return $this->record(FundEntry::TYPE_DEPOSIT, $amount, $note, $by);
    }

    public function withdraw(int $amount, string $note, User $by): FundEntry
    {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'المبلغ لازم يكون أكبر من صفر.']);
        }
        if (trim($note) === '') {
            throw ValidationException::withMessages(['note' => 'اكتبي سبب السحب.']);
        }
        if ($amount > $this->balance()) {
            throw ValidationException::withMessages(['amount' => 'الرصيد ما بيكفي — الرصيد الحالي '.number_format($this->balance()).' ل.س.']);
        }

        return $this->record(FundEntry::TYPE_WITHDRAW, -$amount, $note, $by);
    }

    /** موازنة: الرصيد الفعلي (المعدود) — منسجّل الفرق */
    public function adjustTo(int $actualBalance, string $note, User $by): FundEntry
    {
        if (trim($note) === '') {
            throw ValidationException::withMessages(['note' => 'اكتبي سبب الموازنة.']);
        }
        $diff = $actualBalance - $this->balance();
        if ($diff === 0) {
            throw ValidationException::withMessages(['amount' => 'الرصيد مطابق — ما في فرق.']);
        }

        return $this->record(FundEntry::TYPE_ADJUST, $diff, $note, $by);
    }

    private function record(string $type, int $amount, ?string $note, User $by, ?int $basketId = null): FundEntry
    {
        if ($amount === 0 || ($type !== FundEntry::TYPE_ADJUST && $type !== FundEntry::TYPE_WITHDRAW && $amount < 0)) {
            throw ValidationException::withMessages(['amount' => 'المبلغ لازم يكون أكبر من صفر.']);
        }

        return DB::transaction(function () use ($type, $amount, $note, $by, $basketId) {
            $last = FundEntry::lockForUpdate()->latest('id')->value('balance_after_syp') ?? 0;

            return FundEntry::create([
                'type' => $type,
                'amount_syp' => $amount,
                'balance_after_syp' => $last + $amount,
                'procurement_batch_id' => $basketId,
                'note' => $note !== null ? mb_substr(trim($note), 0, 255) : null,
                'user_id' => $by->id,
            ]);
        });
    }
}
