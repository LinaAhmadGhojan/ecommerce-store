@php
    $n = fn ($v) => number_format((int) $v);
    $items = collect($r['items']);
    $total = $items->sum('qty');
    $lost = $items->whereIn('status', ['missing', 'damaged'])->sum('qty');
    $before = $r['due'] + $r['deduct'];   // المبلغ قبل خصم الناقص
    $paid = collect($r['payments'])->sum('amount');

    // أبيض وأسود للطابعة الحرارية (الأساس) — أو بلمسة فيروزي
    $bw = $bw ?? true;
    $ink = $bw ? '#000' : '#013E45';
    $accent = $bw ? '#000' : '#016D77';
    $soft = $bw ? '#F2F2F2' : '#EEF6F6';
    $line = $bw ? '#000' : '#9FC3C6';
    $status = ['found' => 'وصلت', 'missing' => 'ناقصة', 'damaged' => 'تالفة', 'pending' => '—'];

    $bag = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="240 150 520 560"><path d="M385 300 C385 150 615 150 615 300" fill="none" stroke="'.$accent.'" stroke-width="46" stroke-linecap="round"/><path d="M315 285 H685 a36 36 0 0 1 36 33 L748 520 C752 560 735 590 700 600 H590 L500 700 L410 600 H300 C265 590 248 560 252 520 L279 318 a36 36 0 0 1 36 -33 Z" fill="'.$accent.'"/><path d="M408 445 L474 511 L598 377" fill="none" stroke="'.($bw ? '#fff' : '#FFC933').'" stroke-width="60" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    $svg = fn ($d) => 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="'.$accent.'" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'.$d.'</svg>');
    $icon = [
        'user' => $svg('<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>'),
        'pin' => $svg('<path d="M12 22s7-7 7-12a7 7 0 1 0-14 0c0 5 7 12 7 12z"/><circle cx="12" cy="10" r="2.5"/>'),
        'cal' => $svg('<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>'),
        'truck' => $svg('<path d="M3 6h11v10H3zM14 9h4l3 3v4h-7z"/><circle cx="7" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>'),
        'box' => $svg('<path d="M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8"/>'),
    ];
    $code = $r['parcel_code'] ?: 'W-'.$r['no'];
@endphp
<html dir="rtl"><head><style>
    body { font-family: cairo; color: {{ $ink }}; font-size: 7pt; direction: rtl; line-height: 1.25; }
    .num { font-family: mont; }
    table { border-collapse: collapse; }
    .lbl { font-size: 6.2pt; color: {{ $bw ? '#333' : '#5A7275' }}; }
    .card { background: {{ $soft }}; border-radius: 2mm; }
    .grid td { border-bottom: 0.2mm solid {{ $line }}; padding: 0.5mm 0.8mm; font-size: 6.8pt; line-height: 1.15; }
    .grid th { background: {{ $soft }}; padding: 1mm 0.8mm; font-size: 6.5pt; font-weight: bold; text-align: center; }
</style></head><body>


{{-- الرأس: الهوية + رقم الطلب والتاريخ --}}
<table style="width:100%;">
    <tr>
        <td style="width:50%; vertical-align:middle;">
            <table><tr>
                <td style="padding-left:1.5mm;"><img src="data:image/svg+xml;base64,{{ base64_encode($bag) }}" style="width:11mm; height:11mm;"></td>
                <td>
                    <div style="font-family:cairoblack; font-size:19pt; line-height:1;">وصلة</div>
                    <div style="font-size:6pt;">من كل العالم لباب بيتك</div>
                </td>
            </tr></table>
        </td>
        <td style="width:50%; vertical-align:middle; border-right:0.3mm solid {{ $ink }}; padding-right:2.5mm;">
            <div class="lbl">رقم الطلب:</div>
            <div class="num" style="font-size:10.5pt; font-weight:bold;"><bdo dir="ltr">{{ $code }}</bdo></div>
            <table style="margin-top:0.8mm;"><tr>
                <td style="padding-left:1mm;"><img src="{{ $icon['cal'] }}" style="width:4mm; height:4mm;"></td>
                <td><span class="lbl">تاريخ الطلب:</span> <span class="num"><bdo dir="ltr">{{ $date }}</bdo></span></td>
            </tr></table>
        </td>
    </tr>
</table>

<div style="border-top:0.3mm solid {{ $line }}; margin:2mm 0;"></div>

{{-- الزبونة + مكان التسليم --}}
<table style="width:100%;">
    <tr>
        <td style="width:49%; vertical-align:top; background:{{ $soft }}; padding:1.8mm 2mm; border-radius:2mm;">
            <table style="width:100%;"><tr>
                <td style="font-family:cairoblack; font-size:8pt;">معلومات الزبونة</td>
                <td style="text-align:left; width:6mm;"><img src="{{ $icon['user'] }}" style="width:4.5mm; height:4.5mm;"></td>
            </tr></table>
            <table style="width:100%; margin-top:1mm; border-top:0.2mm solid {{ $line }};">
                <tr><td class="lbl" style="padding-top:0.8mm;">الاسم:</td></tr>
                <tr><td style="font-weight:bold; font-size:8pt;">{{ $r['name'] }}</td></tr>
                <tr><td class="lbl" style="padding-top:0.6mm;">رقم الهاتف:</td></tr>
                <tr><td class="num" style="font-size:7.5pt;"><bdo dir="ltr">{{ $r['phone'] ?: '—' }}</bdo></td></tr>
            </table>
        </td>
        <td style="width:2%;"></td>
        <td style="width:49%; vertical-align:top; background:{{ $soft }}; padding:1.8mm 2mm; border-radius:2mm;">
            <table style="width:100%;"><tr>
                <td style="font-family:cairoblack; font-size:8pt;">مكان التسليم</td>
                <td style="text-align:left; width:6mm;"><img src="{{ $icon['pin'] }}" style="width:4.5mm; height:4.5mm;"></td>
            </tr></table>
            <table style="width:100%; margin-top:1mm; border-top:0.2mm solid {{ $line }};">
                <tr><td class="lbl" style="padding-top:0.8mm;">الاستلام:</td></tr>
                <tr><td style="font-weight:bold; font-size:8pt;">{{ $r['pickup'] ?: 'يُحدَّد مع الزبونة' }}</td></tr>
                <tr><td class="lbl" style="padding-top:0.6mm;">الشحن:</td></tr>
                <tr><td style="font-size:7.5pt;">{{ $r['carrier'] ?: 'توصيل وصلة' }}@if ($r['waybill']) · <span class="num"><bdo dir="ltr">{{ $r['waybill'] }}</bdo></span>@endif</td></tr>
            </table>
        </td>
    </tr>
</table>

{{-- المجاميع + باركود الطرد --}}
<table style="width:100%; margin-top:2mm;" autosize="1">
    <tr>
        <td style="width:55%; vertical-align:top; background:{{ $soft }}; padding:1.5mm 2mm; border-radius:2mm;">
            <div>
                <table style="width:100%;">
                    <tr><td>إجمالي عدد القطع:</td><td style="text-align:left;" class="num">{{ $total }}</td></tr>
                    <tr><td>المجموع:</td><td style="text-align:left;" class="num">{{ $n($before) }}</td></tr>
                    @if ($r['deduct'] > 0)
                        <tr><td>خصم {{ $lost }} قطعة ناقصة/تالفة:</td><td style="text-align:left;" class="num">− {{ $n($r['deduct']) }}</td></tr>
                    @endif
                    <tr><td>المدفوع:</td><td style="text-align:left;" class="num">− {{ $n($paid) }}</td></tr>
                </table>
                <table style="width:100%; margin-top:1mm; background:#000; border-radius:1.5mm;">
                    <tr>
                        <td style="padding:1.2mm 2mm; color:#fff; font-weight:bold;">
                            {{ $r['credit'] > 0 ? 'إلك عنا:' : ($r['balance'] > 0 ? 'الباقي عند الاستلام:' : 'مدفوع بالكامل') }}
                        </td>
                        <td style="padding:1.2mm 2mm; color:#fff; text-align:left; font-size:10pt; font-weight:bold;">
                            @if ($r['credit'] > 0)<span class="num">{{ $n($r['credit']) }}</span> ل.س @elseif ($r['balance'] > 0)<span class="num">{{ $n($r['balance']) }}</span> ل.س @else ✓ @endif
                        </td>
                    </tr>
                </table>
            </div>
        </td>
        <td style="width:45%; vertical-align:middle; text-align:center; padding-right:2mm;">
            <div style="border:0.2mm solid {{ $line }}; border-radius:2mm; padding:1.5mm 0.5mm;">
                <barcode code="{{ $code }}" type="C128B" size="0.62" height="1.1" />
                <div class="num" style="font-size:8pt; font-weight:bold;"><bdo dir="ltr">{{ $code }}</bdo></div>
            </div>
        </td>
    </tr>
</table>

{{-- القطع: الجدول بيكمل لحاله عالصفحات الجاية (العناوين بتتكرر) --}}
<table class="grid" style="width:100%; margin-top:2mm; border:0.2mm solid {{ $line }};" repeat_header="1">
    <thead>
        <tr><th colspan="7" style="text-align:right; background:#fff; font-size:6.5pt;">قطع الطلب <span class="num"><bdo dir="ltr">{{ $code }}</bdo></span> · {{ $r['name'] }} · {{ $total }} قطعة</th></tr>
        <tr>
            <th style="width:7mm;">#</th>
            <th style="text-align:right;">القطعة</th>
            <th>اللون</th>
            <th>المقاس</th>
            <th style="width:6mm;">العدد</th>
            <th>الحالة</th>
            <th>السعر</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($items as $it)
            <tr>
                <td class="num" style="text-align:center; font-size:6pt;">{{ $it['no'] }}</td>
                <td>{{ \Illuminate\Support\Str::limit($it['name'], 24) }}</td>
                <td style="text-align:center;">{{ $it['color'] ?: '—' }}</td>
                <td style="text-align:center;" class="num">{{ $it['size'] ?: '—' }}</td>
                <td style="text-align:center;" class="num">{{ $it['qty'] }}</td>
                <td style="text-align:center; {{ in_array($it['status'], ['missing', 'damaged'], true) ? 'font-weight:bold;' : '' }}">{{ $status[$it['status']] ?? '—' }}</td>
                <td style="text-align:center;" class="num">{{ $it['price'] ? $n($it['price']) : '—' }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<div style="border-top:0.3mm solid {{ $line }}; margin:2mm 0 1.5mm;"></div>

{{-- الفوتر --}}
<table style="width:100%;">
    <tr>
        <td style="width:50%; vertical-align:middle;">
            <table><tr>
                <td><barcode code="{{ $code }}" type="QR" size="0.38" error="M" disableborder="1" /></td>
                <td style="padding-right:1mm;">
                    <div style="font-weight:bold;">تابعي طلبك</div>
                    <div class="lbl">أي ملاحظة خبرينا خلال 24 ساعة من الاستلام</div>
                </td>
            </tr></table>
        </td>
        <td style="width:50%; vertical-align:middle; border-right:0.2mm solid {{ $line }}; padding-right:2mm;">
            <div style="font-weight:bold;">شكراً لاختيارك وصلة</div>
            <div class="lbl num"><bdo dir="ltr">@wasla.store.sy</bdo></div>
            <div class="lbl num"><bdo dir="ltr">+963 939 052 948</bdo></div>
        </td>
    </tr>
</table>

</body></html>
