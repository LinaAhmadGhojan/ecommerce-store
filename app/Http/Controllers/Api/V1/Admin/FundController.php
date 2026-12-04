<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\FundEntry;
use App\Models\ProcurementBatch;
use App\Services\Baskets\FundService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** /api/v1/admin/fund — صندوق وصلة وأرشفة السلال (للمديرة). */
class FundController extends Controller
{
    public function __construct(private FundService $fund) {}

    public function index(Request $request): JsonResponse
    {
        $q = FundEntry::with(['basket:id,title', 'user:id,name'])->latest('id');
        if ($type = $request->query('type')) {
            $q->where('type', $type);
        }
        if ($from = $request->query('from')) {
            $q->whereDate('created_at', '>=', $from);
        }
        if ($to = $request->query('to')) {
            $q->whereDate('created_at', '<=', $to);
        }
        $page = $q->paginate(30);

        return response()->json([
            'balance_syp' => $this->fund->balance(),
            'percent' => $this->fund->percent(),
            'totals' => [
                'in_syp' => (int) FundEntry::where('amount_syp', '>', 0)->sum('amount_syp'),
                'out_syp' => (int) -FundEntry::where('amount_syp', '<', 0)->sum('amount_syp'),
            ],
            'to_archive' => ProcurementBatch::where('status', '!=', ProcurementBatch::STATUS_OPEN)->whereNull('archived_at')
                ->latest('id')->get(['id', 'title', 'stage'])->map(fn ($b) => ['id' => $b->id, 'title' => $b->title, 'ready' => $b->stage === 'ready']),
            'archived' => ProcurementBatch::whereNotNull('archived_at')->latest('archived_at')->limit(20)->get(['id', 'title', 'archived_at', 'profit_syp'])
                ->map(fn ($b) => [
                    'id' => $b->id, 'title' => $b->title, 'archived_at' => $b->archived_at?->toIso8601String(), 'profit_syp' => $b->profit_syp,
                    'share_syp' => (int) FundEntry::where('type', FundEntry::TYPE_BASKET_SHARE)->where('procurement_batch_id', $b->id)->sum('amount_syp'),
                ]),
            'data' => collect($page->items())->map(fn (FundEntry $e) => [
                'id' => $e->id,
                'type' => $e->type,
                'type_label' => FundEntry::LABELS[$e->type] ?? $e->type,
                'amount_syp' => $e->amount_syp,
                'balance_after_syp' => $e->balance_after_syp,
                'note' => $e->note,
                'basket' => $e->basket ? ['id' => $e->basket->id, 'title' => $e->basket->title] : null,
                'by' => $e->user?->name,
                'at' => $e->created_at?->toIso8601String(),
            ]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:deposit,withdraw,adjust'],
            'amount_syp' => ['required', 'integer', 'min:0', 'max:100000000000'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'amount_syp.required' => 'أدخلي المبلغ.',
            'type.in' => 'نوع الحركة غير معروف.',
        ]);

        $user = $request->user();
        $note = trim((string) ($data['note'] ?? ''));
        $entry = match ($data['type']) {
            'deposit' => $this->fund->deposit($data['amount_syp'], $note ?: null, $user),
            'withdraw' => $this->fund->withdraw($data['amount_syp'], $note, $user),
            'adjust' => $this->fund->adjustTo($data['amount_syp'], $note, $user),
        };

        return response()->json(['id' => $entry->id, 'balance_syp' => $entry->balance_after_syp], 201);
    }

    /** GET /baskets/{basket}/archive — ملخص قبل الأرشفة */
    public function archivePreview(ProcurementBatch $basket): JsonResponse
    {
        return response()->json($this->fund->archivePreview($basket) + [
            'percent' => $this->fund->percent(),
            'archived_at' => $basket->archived_at?->toIso8601String(),
            'is_open' => $basket->isOpen(),
            'share_added' => FundEntry::where('type', FundEntry::TYPE_BASKET_SHARE)->where('procurement_batch_id', $basket->id)->exists(),
        ]);
    }

    public function archive(Request $request, ProcurementBatch $basket): JsonResponse
    {
        return response()->json($this->fund->archive($basket, $request->user()));
    }

    public function share(Request $request, ProcurementBatch $basket): JsonResponse
    {
        $data = $request->validate(['amount_syp' => ['required', 'integer', 'min:1', 'max:100000000000']], ['amount_syp.required' => 'أدخلي المبلغ.']);
        if (! $basket->archived_at) {
            abort(422, 'أرشفي السلة أولاً.');
        }
        $entry = $this->fund->addBasketShare($basket, $data['amount_syp'], $request->user());

        return response()->json(['balance_syp' => $entry->balance_after_syp], 201);
    }
}
