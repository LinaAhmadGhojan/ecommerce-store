<?php

namespace App\Services\Baskets;

use App\Models\ProcurementBatch;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Models\PurchaseRequestPayment;
use App\Models\Role;
use App\Models\ShipmentStage;
use App\Models\StageEvent;
use App\Models\User;
use App\Notifications\BasketUpdateNotification;
use App\Services\Admin\OverviewService;
use App\Services\CurrencyService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * عمليات السلة (D4.2). كل عملية تعيد حساب الأرقام وتكتبها، وتمنع الأخطاء بدل أن تسمح بها.
 */
class BasketService
{
    public function __construct(
        private BasketCalculator $calculator,
        private CurrencyService $currency,
    ) {
    }

    // ── السلة ─────────────────────────────────────────

    /** سلة جديدة: الاسم والتاريخان فقط. سعر الصرف والرسوم وسعر الكرتون تُثبَّت من الإعدادات الحالية. */
    /** عملات الزبونة داخل السلة. */
    public const CURRENCIES = ['SYP', 'USD', 'AED'];

    /** كم ليرة بالوحدة الواحدة من العملة، بسعر صرف السلة (الدولار = سعر الدرهم × 3.6725). */
    public function sypPerUnit(ProcurementBatch $basket, string $currency): float
    {
        return match ($currency) {
            'AED' => (float) $basket->exchange_rate,
            'USD' => (float) $basket->exchange_rate * (float) config('currency.aed_per_usd', 3.6725),
            default => 1.0,
        };
    }

    /** مبلغ بعملة الزبونة ← ليرة (مقرّبة). null يبقى null. */
    public function toSyp(ProcurementBatch $basket, string $currency, float|int|string|null $amount): ?int
    {
        if ($amount === null || $amount === '') {
            return null;
        }

        return (int) round((float) $amount * $this->sypPerUnit($basket, $currency));
    }

    /** ليرة ← عملة الزبونة (لعرض ما عليها وما دفعته بعملتها). */
    public function fromSyp(ProcurementBatch $basket, string $currency, float|int $syp): float
    {
        $per = $this->sypPerUnit($basket, $currency);

        return $per > 0 ? round($syp / $per, 2) : 0.0;
    }

    public function create(array $data, ?User $by): ProcurementBatch
    {
        $starts = isset($data['starts_at']) ? Carbon::parse($data['starts_at']) : today();
        $ends = isset($data['ends_at']) ? Carbon::parse($data['ends_at']) : $starts->copy()->addDays(config('panel.baskets.default_days', 7));

        $basket = ProcurementBatch::create([
            'reference' => ProcurementBatch::nextReference(),
            'title' => $data['title'] ?? ('سلة '.$starts->day.' '.self::MONTHS[$starts->month]),
            'status' => ProcurementBatch::STATUS_OPEN,
            'starts_at' => $starts,
            'ends_at' => $ends,
            // سعر الدرهم تدخله الموظفة عند إنشاء السلة (بدونه: آخر سعر من الإعدادات، مثلاً للبوت)
            'exchange_rate' => isset($data['exchange_rate']) ? (float) $data['exchange_rate'] : $this->currency->currentAedToSypRate(),
            'carton_fee_aed' => app(\App\Services\Admin\PanelSettings::class)->cartonFeeAed(),
            'product_fee_syp' => $this->currency->productFeeAed(),
            'accessory_fee_syp' => $this->currency->accessoryFeeAed(),
            'created_by' => $by?->id,
        ]);

        $this->touched();

        return $basket;
    }

    /** تعديل: الاسم، التاريخان، الكراتين، سعر الكرتون، سعر الصرف (قبل التسكير فقط للأرقام). */
    public function update(ProcurementBatch $basket, array $data): ProcurementBatch
    {
        $moneyFields = ['cartons_count', 'carton_fee_aed', 'exchange_rate'];
        if (! $basket->isOpen() && array_intersect(array_keys($data), $moneyFields)) {
            throw ValidationException::withMessages(['basket' => 'السلة مُسكّرة — لا يمكن تغيير الكراتين أو الأسعار بعد التسكير.']);
        }

        // سعر شي إن ممكن يتعدّل حتى بعد التسكير (الفاتورة أحياناً بتوصل بعدين)
        $basket->fill(array_intersect_key($data, array_flip(['title', 'starts_at', 'ends_at', 'notes', 'shein_total_aed', ...$moneyFields])));
        $basket->save();

        return $this->recalculate($basket);
    }

    // ── الزبائن والقطع ────────────────────────────────

    /**
     * إضافة زبونة مع قطعها. لو الزبونة موجودة في السلة تُضاف القطع لطلبها نفسه.
     *
     * @param  list<array{product_name?: string, price_aed: float|string, quantity?: int, size?: string, color?: string, kind?: string, image?: UploadedFile|null}>  $items
     */
    public function addCustomer(ProcurementBatch $basket, User $customer, array $items, ?string $note = null, array $terms = []): PurchaseRequest
    {
        $this->assertOpen($basket);

        return DB::transaction(function () use ($basket, $customer, $items, $note, $terms) {
            $pr = PurchaseRequest::query()
                ->where('procurement_batch_id', $basket->id)
                ->where('customer_id', $customer->id)
                ->whereNotIn('status', [PurchaseRequest::STATUS_CANCELLED, PurchaseRequest::STATUS_REJECTED])
                ->first();

            $pr ??= PurchaseRequest::create([
                'customer_id' => $customer->id,
                'procurement_batch_id' => $basket->id,
                'status' => PurchaseRequest::STATUS_CUSTOMER_APPROVED,
                'admin_notes' => $note,
                'customer_approved_at' => now(),
                'quoted_at' => now(),
                'currency' => in_array($terms['currency'] ?? null, self::CURRENCIES, true) ? $terms['currency'] : 'SYP',
            ]);

            // المبلغ الكلي المتفق عليه («السعر 122 الف»): طلب ثانٍ لنفس الزبونة يُضاف على مبلغها
            if (isset($terms['agreed_total_syp']) && $terms['agreed_total_syp'] !== null) {
                $current = $pr->agreed_total_syp !== null
                    ? (float) $pr->agreed_total_syp
                    : (float) $pr->items()->get()->sum(fn ($i) => (float) $i->price_syp * $i->quantity);
                $pr->agreed_total_syp = $current + (float) $terms['agreed_total_syp'];
            }
            if (! empty($terms['pickup_location'])) {
                $pr->pickup_location = mb_substr($terms['pickup_location'], 0, 160);
            }
            if ($pr->isDirty()) {
                $pr->save();
            }

            foreach ($items as $item) {
                $this->createItem($basket, $pr, $item);
            }

            $this->recalculate($basket);

            return $pr->fresh(['items', 'customer', 'payments']);
        });
    }

    /** تعديل المبلغ الكلي المتفق عليه ومكان الاستلام (null للمبلغ = العودة لمجموع أسعار القطع) */
    public function setTerms(ProcurementBatch $basket, PurchaseRequest $pr, array $terms): PurchaseRequest
    {
        $this->assertBelongs($basket, $pr);
        if (array_key_exists('agreed_total_syp', $terms)) {
            $this->assertOpen($basket);
            $pr->agreed_total_syp = $terms['agreed_total_syp'];
        }
        if (array_key_exists('pickup_location', $terms)) {
            $pr->pickup_location = $terms['pickup_location'] ? mb_substr($terms['pickup_location'], 0, 160) : null;
        }
        $pr->save();
        $this->recalculate($basket);

        return $pr->fresh();
    }

    public function addItem(ProcurementBatch $basket, PurchaseRequest $pr, array $item): PurchaseRequestItem
    {
        $this->assertOpen($basket);
        $this->assertBelongs($basket, $pr);

        $created = $this->createItem($basket, $pr, $item);
        $this->recalculate($basket);

        return $created->fresh();
    }

    public function updateItem(ProcurementBatch $basket, PurchaseRequestItem $item, array $data): PurchaseRequestItem
    {
        $this->assertOpen($basket);
        $this->assertBelongs($basket, $item->purchaseRequest);

        if (isset($data['image']) && $data['image'] instanceof UploadedFile) {
            $data['image_path'] = $this->storeImage($basket, $data['image']);
        }

        $item->fill(array_intersect_key($data, array_flip(['product_name', 'price_syp', 'price_aed', 'quantity', 'size', 'color', 'kind', 'image_path'])));
        $item->save();
        $this->recalculate($basket);

        return $item->fresh();
    }

    public function removeItem(ProcurementBatch $basket, PurchaseRequestItem $item): void
    {
        $this->assertOpen($basket);
        $this->assertBelongs($basket, $item->purchaseRequest);

        $item->delete();
        $this->recalculate($basket);
    }

    /** إزالة زبونة: فقط إن لم تدفع شيئاً (المال المسجّل لا يضيع). */
    public function removeCustomer(ProcurementBatch $basket, PurchaseRequest $pr): void
    {
        $this->assertOpen($basket);
        $this->assertBelongs($basket, $pr);

        if ($pr->payments()->whereIn('status', [PurchaseRequestPayment::STATUS_CONFIRMED, PurchaseRequestPayment::STATUS_SUBMITTED])->exists()) {
            throw ValidationException::withMessages(['customer' => 'لهذه الزبونة دفعات مسجّلة — لا يمكن حذفها من السلة. ألغي الدفعة أولاً أو انقلي قطعها.']);
        }

        DB::transaction(function () use ($pr) {
            $pr->payments()->delete();
            $pr->items()->delete();
            $pr->delete();
        });

        $this->recalculate($basket);
    }

    /** زبونة سريعة بالاسم والهاتف (كثير من الزبائن يأتون من واتساب بلا حساب). */
    public function quickCustomer(string $name, ?string $phone): User
    {
        $phone = $phone !== null ? preg_replace('/\D+/', '', $phone) : null;

        $existing = $phone ? User::where('phone', $phone)->first() : null;
        if ($existing) {
            return $existing;
        }

        return User::create([
            'name' => $name,
            'phone' => $phone ?: null,
            // بريد مؤقت على نطاق .invalid المحجوز — لا يستقبل رسائل أبداً، ويُستبدل عند تسجيلها بنفسها
            'email' => 'guest-'.($phone ?: 'np').'-'.Str::lower(Str::random(8)).'@guest.wasla.invalid',
            'password' => Hash::make(Str::random(40)),
            'role_id' => Role::where('name', 'customer')->value('id'),
            'is_active' => true,
        ]);
    }

    // ── الدفعات ──────────────────────────────────────

    /** تسجيل دفعة (عربون أو جزء من الباقي) — نقداً أو شام كاش. تُسجّل مؤكدة لأن الموظفة استلمتها. */
    public function recordPayment(ProcurementBatch $basket, PurchaseRequest $pr, int $amountSyp, string $method, ?string $note, User $by): PurchaseRequestPayment
    {
        $this->assertBelongs($basket, $pr);

        if ($amountSyp <= 0) {
            throw ValidationException::withMessages(['amount_syp' => 'المبلغ يجب أن يكون أكبر من صفر.']);
        }

        // حماية من التسجيل المكرر (ضغطتان على الزر): نفس المبلغ لنفس الزبونة خلال دقيقتين
        $duplicate = $pr->payments()
            ->where('amount_syp', $amountSyp)
            ->where('status', PurchaseRequestPayment::STATUS_CONFIRMED)
            ->where('created_at', '>=', now()->subMinutes(2))
            ->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['amount_syp' => 'سُجّلت دفعة بنفس المبلغ لهذه الزبونة قبل لحظات — تأكدي أنها ليست مكررة.']);
        }

        // لا دفعة أكبر من الباقي عليها
        $c = $this->calculator->calculate($basket)['customers'][$pr->id] ?? null;
        if ($c !== null && $amountSyp > $c['balance_syp']) {
            throw ValidationException::withMessages(['amount_syp' => $c['balance_syp'] > 0
                ? 'المبلغ أكبر من الباقي عليها ('.number_format($c['balance_syp']).' ل.س).'
                : 'هذه الزبونة مسدّدة بالكامل — لا باقٍ عليها.']);
        }

        $payment = $pr->payments()->create([
            'amount_syp' => $amountSyp,
            'method' => $method,
            'status' => PurchaseRequestPayment::STATUS_CONFIRMED,
            'admin_notes' => $note,
            'submitted_at' => now(),
            'confirmed_at' => now(),
            'confirmed_by' => $by->id,
        ]);

        $this->recalculate($basket);

        return $payment;
    }

    // ── التسكير والمراحل ──────────────────────────────

    /**
     * تسكير السلة: لا تسكير لسلة فارغة أو بلا عدد كراتين. تُثبَّت الأرقام، وتُسجَّل مرحلة «تم الطلب»
     * ويصل إشعار لكل زبونة بالباقي والموعد، وتُفتح سلة جديدة للطلبات اللاحقة.
     *
     * @return array{basket: ProcurementBatch, next: ProcurementBatch}
     */
    /** @param  array{0: Carbon, 1: Carbon}|null  $eta  موعد يدوي بدل الحساب التلقائي */
    public function close(ProcurementBatch $basket, User $by, ?array $eta = null): array
    {
        $this->assertOpen($basket);

        $summary = $this->calculator->calculate($basket)['summary'];
        if ($summary['pieces'] === 0) {
            throw ValidationException::withMessages(['basket' => 'السلة فارغة — أضيفي زبونة وقطعاً قبل التسكير.']);
        }
        if (! $basket->cartons_count) {
            throw ValidationException::withMessages(['cartons_count' => 'أدخلي عدد الكراتين قبل التسكير حتى يُحسب الشحن.']);
        }

        return DB::transaction(function () use ($basket, $by, $eta) {
            $this->recalculate($basket);

            $basket->forceFill([
                'status' => ProcurementBatch::STATUS_CLOSED,
                'closed_at' => now(),
                'closed_by' => $by->id,
            ])->save();

            $basket->purchaseRequests()
                ->whereNotIn('status', [PurchaseRequest::STATUS_CANCELLED, PurchaseRequest::STATUS_REJECTED])
                ->update(['status' => PurchaseRequest::STATUS_PURCHASING]);

            $this->advanceStage($basket, 'ordered', $by, eta: $eta);
            app(\App\Services\Marketing\CommissionService::class)->onBasketClosed($basket);
            app(\App\Services\Telegram\TeamChannel::class)->basketClosed($basket, $by);

            $length = $basket->starts_at && $basket->ends_at
                ? max(1, $basket->starts_at->diffInDays($basket->ends_at))
                : config('panel.baskets.default_days', 7);
            $next = $this->create(['starts_at' => today(), 'ends_at' => today()->addDays($length)], $by);

            return ['basket' => $basket->fresh(), 'next' => $next];
        });
    }

    /** تحديث مرحلة السلة بضغطة: يتحرك الموعد المتوقع ويصل إشعار لكل زبائنها. */
    public function advanceStage(ProcurementBatch $basket, string $stageKey, User $by, ?string $note = null, ?Carbon $at = null, ?array $eta = null): StageEvent
    {
        if ($basket->isOpen()) {
            throw ValidationException::withMessages(['stage' => 'سكّري السلة أولاً، ثم حدّثي مراحل الشحن.']);
        }

        $stage = ShipmentStage::active()->where('key', $stageKey)->first();
        if (! $stage) {
            throw ValidationException::withMessages(['stage' => 'المرحلة غير معروفة.']);
        }

        $at ??= now();
        [$from, $to] = $eta ?? $this->etaFrom($stage, $at);

        $event = StageEvent::create([
            'procurement_batch_id' => $basket->id,
            'shipment_stage_id' => $stage->id,
            'happened_at' => $at,
            'note' => $note,
            'user_id' => $by->id,
        ]);

        $basket->forceFill([
            'stage' => $stage->key,
            'stage_at' => $at,
            'eta_from' => $from,
            'eta_to' => $to,
            'eta_note' => null,
            'purchased_at' => $stage->key === 'ordered' ? $at : $basket->purchased_at,
        ])->save();

        $statusByStage = ['ordered' => PurchaseRequest::STATUS_PURCHASED, 'ready' => PurchaseRequest::STATUS_RECEIVED];
        if (isset($statusByStage[$stage->key])) {
            $basket->purchaseRequests()
                ->whereNotIn('status', [PurchaseRequest::STATUS_CANCELLED, PurchaseRequest::STATUS_REJECTED])
                ->update(['status' => $statusByStage[$stage->key]]);
        }

        if ($stage->key === 'ready') {
            app(\App\Services\Marketing\CommissionService::class)->onBasketReady($basket);
        }

        $event->update(['notified_count' => $this->notifyCustomers($basket, $stage->key, $stage->name, $stage->message_template)]);
        $this->touched();

        return $event;
    }

    /** تثبيت موعد يدوياً مع سبب (مثل تأخير الجمارك) — يُبلَّغ كل زبائن السلة. */
    public function setEta(ProcurementBatch $basket, Carbon $from, Carbon $to, string $note): ProcurementBatch
    {
        $basket->forceFill(['eta_from' => $from, 'eta_to' => $to, 'eta_note' => $note])->save();

        $this->notifyCustomers($basket, 'eta_changed', 'تغيّر موعد التسليم', 'تغيّر موعد طلبك إلى {eta}. السبب: '.$note);

        return $basket;
    }

    // ── مساعدات ───────────────────────────────────────

    /** أسماء الأشهر الشامية كما تقرؤها الزبونة: «19–21 كانون الأول» */
    private const MONTHS = [1 => 'كانون الثاني', 'شباط', 'آذار', 'نيسان', 'أيار', 'حزيران', 'تموز', 'آب', 'أيلول', 'تشرين الأول', 'تشرين الثاني', 'كانون الأول'];

    public static function arabicRange(Carbon $from, Carbon $to): string
    {
        $day = fn (Carbon $d) => $d->day.' '.self::MONTHS[$d->month];

        if ($from->isSameDay($to)) {
            return $day($from);
        }

        return $from->month === $to->month && $from->year === $to->year
            ? $from->day.'–'.$day($to)
            : $day($from).' – '.$day($to);
    }

    public function recalculate(ProcurementBatch $basket): ProcurementBatch
    {
        $basket->unsetRelation('purchaseRequests');
        $this->calculator->apply($basket);
        $this->touched();

        return $basket->fresh();
    }

    /** الموعد = تاريخ المرحلة + مجموع مدد المراحل الباقية (منها هذه المرحلة)، ويُعرض كمدى. */
    public function etaFrom(ShipmentStage $stage, Carbon $at): array
    {
        $days = (int) ShipmentStage::active()->where('sort', '>=', $stage->sort)->sum('default_days');
        $from = $at->copy()->startOfDay()->addDays($days);

        return [$from, $from->copy()->addDays(config('panel.baskets.eta_spread_days', 2))];
    }

    private function notifyCustomers(ProcurementBatch $basket, string $key, string $title, string $template): int
    {
        $basket->refresh();
        $eta = $basket->eta_from && $basket->eta_to
            ? self::arabicRange($basket->eta_from, $basket->eta_to)
            : 'سنبلغك قريباً';

        $count = 0;
        $requests = $basket->purchaseRequests()->with(['customer', 'payments'])
            ->whereNotIn('status', [PurchaseRequest::STATUS_CANCELLED, PurchaseRequest::STATUS_REJECTED])->get();

        foreach ($requests as $pr) {
            if (! $pr->customer) {
                continue;
            }
            $paid = (float) $pr->payments->where('status', PurchaseRequestPayment::STATUS_CONFIRMED)->sum('amount_syp');
            $balance = max((int) round((float) $pr->final_price_syp - $paid), 0);

            $body = strtr($template, [
                '{eta}' => $eta,
                '{balance}' => number_format($balance).' ل.س',
                '{name}' => $pr->customer->name,
            ]);

            $pr->customer->notify(new BasketUpdateNotification($pr->id, $key, $title, $body));
            $count++;
        }

        return $count;
    }

    private function createItem(ProcurementBatch $basket, PurchaseRequest $pr, array $item): PurchaseRequestItem
    {
        $image = $item['image'] ?? null;

        return $pr->items()->create([
            'product_name' => $item['product_name'] ?? 'قطعة',
            'image_path' => $image instanceof UploadedFile ? $this->storeImage($basket, $image) : ($item['image_path'] ?? null),
            'size' => $item['size'] ?? null,
            'color' => $item['color'] ?? null,
            'kind' => $item['kind'] ?? PurchaseRequestItem::KIND_PRODUCT,
            'quantity' => max(1, (int) ($item['quantity'] ?? 1)),
            'price_syp' => $item['price_syp'] ?? null,
            'price_aed' => $item['price_aed'] ?? null,
            'external_product_id' => $item['external_product_id'] ?? null,
        ]);
    }

    private function storeImage(ProcurementBatch $basket, UploadedFile $file): string
    {
        return $file->store('baskets/'.$basket->id, 'public');
    }

    private function assertOpen(ProcurementBatch $basket): void
    {
        if (! $basket->isOpen()) {
            throw ValidationException::withMessages(['basket' => 'السلة مُسكّرة — لا يمكن تعديل زبائنها أو قطعها.']);
        }
    }

    private function assertBelongs(ProcurementBatch $basket, ?PurchaseRequest $pr): void
    {
        if (! $pr || (int) $pr->procurement_batch_id !== (int) $basket->id) {
            abort(404, 'هذه الزبونة ليست في هذه السلة.');
        }
    }

    private function touched(): void
    {
        Cache::forget(OverviewService::CACHE_KEY);
    }
}
