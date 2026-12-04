<?php

namespace App\Services\Baskets;

use App\Models\ProcurementBatch;
use App\Models\PurchaseRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;

/**
 * ملفات السلة للطباعة:
 *  - ورقة الفرز (A4): كل الزبائن مع الصور والمبالغ ومكان الاستلام.
 *  - الليبلات (10×15 سم): صفحة لكل زبونة بتصميم «مولّد ليبل وصلة».
 *
 * ترجع مسار ملف PDF مؤقت — على المستدعي حذفه بعد الإرسال.
 */
class BasketExport
{
    public function __construct(private BasketCalculator $calculator) {}

    /** @return array{path:string,name:string} */
    public function sheet(ProcurementBatch $basket): array
    {
        [$basket, $calc, $rows] = $this->data($basket);

        $html = view('exports.basket-sheet', [
            'basket' => $basket,
            'summary' => $calc['summary'],
            'rows' => $rows,
            'eta' => $basket->eta_from && $basket->eta_to
                ? BasketService::arabicRange(Carbon::parse($basket->eta_from), Carbon::parse($basket->eta_to)) : null,
            'printedAt' => $this->arabicDate(now()),
        ])->render();

        $pdf = $this->mpdf(['format' => 'A4', 'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 10, 'margin_bottom' => 12]);
        $pdf->SetHTMLFooter('<div class="foot">وصلة · '.e($basket->title).' · صفحة {PAGENO} من {nbpg}</div>');
        $pdf->WriteHTML($html);

        return $this->save($pdf, 'ورقة-الفرز-'.$this->slug($basket));
    }

    /** @return array{path:string,name:string} */
    public function labels(ProcurementBatch $basket, ?int $purchaseRequestId = null, bool $color = true): array
    {
        [$basket, , $rows] = $this->data($basket);
        if ($purchaseRequestId) {
            $rows = array_values(array_filter($rows, fn ($r) => $r['id'] === $purchaseRequestId));
        }
        abort_if($rows === [], 404, 'ما في زبائن بهذه السلة.');

        $pdf = $this->mpdf(['format' => [100, 150], 'margin_left' => 4, 'margin_right' => 4, 'margin_top' => 4, 'margin_bottom' => 3]);
        $date = now()->format('Y/n/j');
        foreach ($rows as $i => $row) {
            if ($i > 0) {
                $pdf->AddPage();
            }
            $pdf->WriteHTML(view(config('panel.label_view', 'exports.label'), ['r' => $row, 'date' => $date, 'qr' => self::QR, 'bw' => ! $color])->render());
        }

        $name = count($rows) === 1
            ? 'ليبل-'.trim((string) preg_replace('/[^\p{L}\p{N}]+/u', '-', $rows[0]['name']), '-')
            : 'ليبلات-'.$this->slug($basket);

        return $this->save($pdf, $name);
    }

    /**
     * وصل الزبونة (10×15) بينحط جوّا الطرد: القطع بصورها وحالتها، المبالغ والدفعات، ورمز الطرد.
     * $withLabel = ليبل الشحن + الوصل لكل زبونة بنفس الملف (صفحتين لكل وحدة).
     *
     * @return array{path:string,name:string}
     */
    public function receipts(ProcurementBatch $basket, ?int $purchaseRequestId = null, bool $withLabel = false, bool $color = true): array
    {
        [$basket, , $rows] = $this->data($basket);
        if ($purchaseRequestId) {
            $rows = array_values(array_filter($rows, fn ($r) => $r['id'] === $purchaseRequestId));
        }
        abort_if($rows === [], 404, 'ما في زبائن بهذه السلة.');

        $pdf = $this->mpdf(['format' => [100, 150], 'margin_left' => 4, 'margin_right' => 4, 'margin_top' => 4, 'margin_bottom' => 4]);
        $date = now()->format('Y/n/j');
        $first = true;
        foreach ($rows as $row) {
            if ($withLabel) {
                // الليبل كله عناصر بموضع ثابت على الصفحة، فالهوامش ما بتأثر عليه
                if (! $first) {
                    $pdf->AddPage();
                }
                $pdf->WriteHTML(view(config('panel.label_view', 'exports.label'), ['r' => $row, 'date' => $date, 'qr' => self::QR, 'bw' => ! $color])->render());
                $pdf->AddPage();
            } elseif (! $first) {
                $pdf->AddPage();
            }
            $pdf->WriteHTML(view('exports.receipt', ['r' => $row, 'date' => $date, 'bw' => ! $color])->render());
            $first = false;
        }

        $who = count($rows) === 1 ? trim((string) preg_replace('/[^\p{L}\p{N}]+/u', '-', $rows[0]['name']), '-') : $this->slug($basket);
        $name = ($withLabel ? 'ليبل-ووصل-' : (count($rows) === 1 ? 'وصل-' : 'وصولات-')).$who;

        return $this->save($pdf, $name);
    }

    /** يحذف الملفات المؤقتة الأقدم من ساعة (احتياط لو فشل الحذف بعد الإرسال) */
    public static function cleanup(): void
    {
        $dir = storage_path('app/exports');
        foreach (glob($dir.'/*') ?: [] as $f) {
            if (is_file($f) && filemtime($f) < time() - 3600) {
                @unlink($f);
            }
        }
    }

    // ───────────────────────────────────────────

    private function data(ProcurementBatch $basket): array
    {
        $basket = $basket->fresh(['purchaseRequests.items', 'purchaseRequests.customer', 'purchaseRequests.payments']);
        $calc = $this->calculator->calculate($basket);

        $rows = $basket->purchaseRequests
            ->filter(fn (PurchaseRequest $pr) => isset($calc['customers'][$pr->id]))
            ->sortBy('id')
            ->values()
            ->map(function (PurchaseRequest $pr, int $i) use ($calc, $basket) {
                $c = $calc['customers'][$pr->id];

                return [
                    'id' => $pr->id,
                    'no' => $basket->id.'-'.($i + 1),
                    'seq' => $i + 1,
                    'name' => (string) ($pr->customer?->name ?? 'بدون اسم'),
                    'phone' => $pr->customer?->phone,
                    'pickup' => $pr->pickup_location,
                    'parcel_code' => $pr->parcel_code,
                    'carrier' => $pr->carrier,
                    'waybill' => $pr->waybill,
                    'deduct' => $c['deduct_syp'],
                    'note' => $this->cleanNote($pr->admin_notes),
                    'pieces' => $c['pieces'],
                    'due' => $c['due_syp'],
                    'paid' => $c['paid_syp'],
                    'balance' => $c['balance_syp'],
                    'deposit_required' => $c['deposit_required_syp'],
                    'unpriced' => $c['unpriced_items'],
                    'credit' => $c['credit_syp'],
                    'basket_title' => $basket->title,
                    'eta' => $basket->eta_from ? BasketService::arabicRange(Carbon::parse($basket->eta_from), Carbon::parse($basket->eta_to ?? $basket->eta_from)) : null,
                    'items' => $pr->items->values()->map(fn ($it, $k) => [
                        'no' => ($i + 1).'.'.($k + 1),
                        'src' => $it->image_path ? $this->thumb($it->image_path) : null,
                        'name' => $it->product_name && $it->product_name !== 'قطعة' ? $it->product_name : 'قطعة '.($k + 1),
                        'color' => $it->color,
                        'size' => $it->size,
                        'qty' => (int) $it->quantity,
                        'price' => $it->price_syp !== null ? (int) round((float) $it->price_syp) : null,
                        'status' => $it->sort_status,
                        'deduct' => (int) ($it->sort_deduct_syp ?? 0),
                    ])->all(),
                    'payments' => $pr->payments->where('status', 'confirmed')->sortBy('id')->map(fn ($p) => [
                        'date' => ($p->confirmed_at ?? $p->created_at)?->format('j/n'),
                        'amount' => (int) round((float) $p->amount_syp),
                        'method' => $p->method === 'sham_cash' ? 'شام كاش' : 'نقداً',
                    ])->values()->all(),
                    'images' => $pr->items->filter(fn ($it) => $it->image_path)
                        ->map(fn ($it) => ['src' => $this->thumb($it->image_path), 'price' => $it->price_syp !== null ? (int) round((float) $it->price_syp) : null])
                        ->filter(fn ($x) => $x['src'])->values()->all(),
                ];
            })
            ->all();

        return [$basket, $calc, $rows];
    }

    /** نسخة مصغّرة JPEG للصورة لتخفيف حجم الملف */
    private function thumb(string $path): ?string
    {
        $disk = Storage::disk('public');
        if (! $disk->exists($path)) {
            return null;
        }
        $src = $disk->path($path);
        $out = storage_path('app/exports/thumbs/'.md5($path.filemtime($src)).'-p.jpg');
        if (is_file($out)) {
            return $out;
        }
        @mkdir(dirname($out), 0775, true);

        $img = @imagecreatefromstring((string) file_get_contents($src));
        if (! $img) {
            return null;
        }

        // قصّ الهوامش البيضاء حوالين الصورة (سكرين شوت شي إن) حتى تبيّن القطعة أكبر
        $cropped = @imagecropauto($img, IMG_CROP_THRESHOLD, 0.12, 0xFFFFFF);
        if ($cropped && imagesx($cropped) > 40 && imagesy($cropped) > 40) {
            imagedestroy($img);
            $img = $cropped;
        }

        // إطار طولي 3:4 أبيض والصورة جوّاته بنسبتها — بلا عصر
        $w = imagesx($img);
        $h = imagesy($img);
        [$fw, $fh] = [540, 720];
        $scale = min($fw / $w, $fh / $h);
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $t = imagecreatetruecolor($fw, $fh);
        imagefill($t, 0, 0, imagecolorallocate($t, 255, 255, 255));
        imagecopyresampled($t, $img, (int) (($fw - $nw) / 2), (int) (($fh - $nh) / 2), 0, 0, $nw, $nh, $w, $h);
        imagejpeg($t, $out, 82);
        imagedestroy($img);
        imagedestroy($t);

        return $out;
    }

    /** البوت بيكتب «من تلغرام · اسم الموظفة · ملاحظة» — منخلّي الملاحظة بس */
    private function cleanNote(?string $note): ?string
    {
        $parts = array_map('trim', explode('·', (string) $note));
        if (($parts[0] ?? '') === 'من تلغرام') {
            $parts = array_slice($parts, 2);
        }
        $parts = array_filter($parts, fn ($p) => $p !== '');

        return $parts ? implode(' · ', $parts) : null;
    }

    private function mpdf(array $opts): Mpdf
    {
        $dirs = (new ConfigVariables)->getDefaults()['fontDir'];
        $fonts = (new FontVariables)->getDefaults()['fontdata'];
        @mkdir(storage_path('app/exports/mpdf'), 0775, true);

        return new Mpdf($opts + [
            'mode' => 'utf-8',
            'tempDir' => storage_path('app/exports/mpdf'),
            'fontDir' => array_merge($dirs, [resource_path('fonts')]),
            'fontdata' => $fonts + [
                'cairo' => ['R' => 'Cairo-Regular.ttf', 'B' => 'Cairo-Bold.ttf', 'useOTL' => 0xFF, 'useKashida' => 75],
                'cairoblack' => ['R' => 'Cairo-Black.ttf', 'B' => 'Cairo-Black.ttf', 'useOTL' => 0xFF, 'useKashida' => 75],
                'mont' => ['R' => 'Montserrat-ExtraBold.ttf', 'B' => 'Montserrat-ExtraBold.ttf'],
            ],
            'default_font' => 'cairo',
            'directionality' => 'rtl',
            'autoLangToFont' => false,
            'autoScriptToLang' => false,
        ]);
    }

    private function save(Mpdf $pdf, string $name): array
    {
        $path = storage_path('app/exports/'.Str::random(24).'.pdf');
        @mkdir(dirname($path), 0775, true);
        $pdf->Output($path, \Mpdf\Output\Destination::FILE);

        return ['path' => $path, 'name' => $name.'.pdf'];
    }

    private function slug(ProcurementBatch $b): string
    {
        return 'سلة-'.$b->id;
    }

    private function arabicDate(Carbon $d): string
    {
        return BasketService::arabicRange($d, $d).' '.$d->year;
    }

    /** نفس رمز QR الموجود بمولّد الليبل (حساب انستغرام وصلة) */
    public const QR = ['11111110001100101001001111111', '10000010011100010010101000001', '10111010001100001101101011101', '10111010000011001010001011101', '10111010011000111010101011101', '10000010101110011001001000001', '11111110101010101010101111111', '00000000011101001110100000000', '10010110100010100001010100000', '10000001111111001110111001001', '10110110000001100111000011110', '11111000000011001010000100110', '11110111110110111101111101011', '10010001010011101001110000000', '00001110001101100100111001111', '00010100000010011100001101010', '10000010000111000101110100010', '01011000011011101000001101001', '10010110101000101010101000011', '00011000101010101111110010011', '10001110111100000011111110100', '00000000111000101001100010111', '11111110000110001100101010010', '10000010101010101001100011110', '10111010011010011100111110011', '10111010111110000111001111110', '10111010001101101011100011101', '10000010000001111111110000010', '11111110111110001100110001010'];
}
