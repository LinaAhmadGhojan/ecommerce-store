@php
    /*
     * وصل الزبونة 100×150 مم (جوّا الطرد) — نفس أسلوب ليبل الشحن:
     * شبكة بخطوط مستقيمة، المبالغ واضحة، والباقي بصندوق أسود. تفاصيل القطع بالفاتورة.
     */
    $bw = $bw ?? true;
    $n = fn ($v) => number_format((int) $v);
    $items = collect($r['items']);
    $total = $items->sum('qty');
    $found = $items->where('status', 'found')->sum('qty');
    $missing = $items->where('status', 'missing')->sum('qty');
    $damaged = $items->where('status', 'damaged')->sum('qty');
    $before = $r['due'] + $r['deduct'];
    $code = $r['parcel_code'] ?: 'W-'.$r['no'];
    $brand = $bw ? '#000' : '#016D77';
    $bag = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="240 150 520 560"><path d="M385 300 C385 150 615 150 615 300" fill="none" stroke="'.$brand.'" stroke-width="50" stroke-linecap="round"/><path d="M315 285 H685 a36 36 0 0 1 36 33 L748 520 C752 560 735 590 700 600 H590 L500 700 L410 600 H300 C265 590 248 560 252 520 L279 318 a36 36 0 0 1 36 -33 Z" fill="'.$brand.'"/><path d="M408 445 L474 511 L598 377" fill="none" stroke="#fff" stroke-width="62" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    $at = fn ($x, $y, $w, $h) => "position:absolute; left:{$x}mm; top:{$y}mm; width:{$w}mm; height:{$h}mm;";
    $hr = fn ($y, $x = 4, $w = 92) => "position:absolute; left:{$x}mm; top:{$y}mm; width:{$w}mm; height:0.45mm; background:#000;";
    $thin = fn ($y) => "position:absolute; left:6mm; top:{$y}mm; width:88mm; height:0.2mm; background:#000;";
    $phone = $r['phone'] ? preg_replace('/^(\d{4})(\d{3})(\d+)$/', '$1 $2 $3', $r['phone']) : '—';

    // سطور المبالغ (بالترتيب)
    $lines = [['المبلغ', $n($before), false]];
    if ($r['deduct'] > 0) {
        $lines[] = ['خصم '.($missing + $damaged).' قطعة ناقصة/تالفة', '− '.$n($r['deduct']), false];
    }
    foreach (array_slice($r['payments'], -4) as $p) {
        $lines[] = ['دفعة '.$p['date'].' · '.$p['method'], '− '.$n($p['amount']), true];
    }
@endphp
<html dir="rtl"><head><style>
    body { font-family: cairo; color: #000; }
    div { direction: rtl; }
    .num { font-family: mont; }
    .cap { font-size: 6.5pt; }
</style></head><body>

<div style="{{ $at(4, 4, 92, 142) }} border: 0.6mm solid #000;"></div>

{{-- ١) الرأس --}}
<div style="{{ $at(70, 6.5, 10, 10) }}"><img src="data:image/svg+xml;base64,{{ base64_encode($bag) }}" style="width:10mm; height:10mm;"></div>
<div style="{{ $at(44, 5.5, 25, 9) }} text-align:right; font-family:cairoblack; font-size:19pt; line-height:1; color:{{ $brand }};">وصلة</div>
<div style="{{ $at(44, 14, 25, 4) }} text-align:right;" class="cap">wasla.store.sy</div>
<div style="{{ $at(6, 6, 36, 6) }} text-align:left; font-family:cairoblack; font-size:11pt;">وصل استلام</div>
<div style="{{ $at(6, 12.5, 36, 5) }} text-align:left; font-size:8pt;" class="num"><bdo dir="ltr">{{ $date }}</bdo></div>
<div style="{{ $hr(20) }}"></div>

{{-- ٢) الزبونة --}}
<div style="{{ $at(6, 22, 88, 4) }} text-align:right;" class="cap">الزبونة</div>
<div style="{{ $at(6, 26, 88, 9) }} text-align:right; font-family:cairoblack; font-size:{{ mb_strlen($r['name']) > 20 ? 13 : 16 }}pt; line-height:1.1;">{{ $r['name'] }}</div>
<div style="{{ $at(6, 35.5, 88, 6) }} text-align:right; font-size:10pt; font-weight:bold;"><span class="num"><bdo dir="ltr">{{ $phone }}</bdo></span>  ·  الاستلام: {{ $r['pickup'] ?: 'يُحدَّد بالاتصال' }}</div>
<div style="{{ $at(6, 41.5, 88, 5) }} text-align:right; font-size:7.5pt;">
    {{ $r['basket_title'] }} · طلب <span class="num"><bdo dir="ltr">{{ $code }}</bdo></span>
    @if ($r['carrier'] || $r['waybill']) · {{ $r['carrier'] }} @if ($r['waybill'])<span class="num"><bdo dir="ltr">{{ $r['waybill'] }}</bdo></span>@endif @endif
</div>
<div style="{{ $hr(48) }}"></div>

{{-- ٣) القطع (العدد بس — التفاصيل بالفاتورة) --}}
<div style="{{ $at(6, 50.5, 28, 22) }} border:0.6mm solid #000;"></div>
<div style="{{ $at(7, 52.5, 26, 5) }} text-align:center;" class="cap">عدد القطع</div>
<div style="{{ $at(7, 57, 26, 13) }} text-align:center; font-size:24pt; font-weight:bold;" class="num">{{ $total }}</div>
<div style="{{ $at(37, 51.5, 57, 5) }} text-align:right;" class="cap">حالة القطع</div>
@if ($found || $missing || $damaged)
    <div style="{{ $at(37, 57, 57, 6) }} text-align:right; font-size:10pt;">وصلت: <b class="num">{{ $found }}</b></div>
    <div style="{{ $at(37, 63, 57, 6) }} text-align:right; font-size:10pt;">
        @if ($missing)ناقصة: <b class="num">{{ $missing }}</b>@endif
        @if ($damaged) {{ $missing ? ' · ' : '' }}تالفة: <b class="num">{{ $damaged }}</b>@endif
        @if (! $missing && ! $damaged)<span style="font-size:8pt;">كل القطع وصلت ✓</span>@endif
    </div>
@else
    <div style="{{ $at(37, 57, 57, 12) }} text-align:right; font-size:8.5pt;">تفاصيل كل قطعة (اللون والمقاس والسعر) بالفاتورة المرفقة.</div>
@endif
<div style="{{ $hr(75) }}"></div>

{{-- ٤) المبالغ --}}
@foreach ($lines as $i => [$label, $value, $small])
    @php $y = 77.5 + $i * 6.2; @endphp
    <div style="{{ $at(30, $y, 64, 6) }} text-align:right; font-size:{{ $small ? 8 : 9.5 }}pt;">{{ $label }}</div>
    <div style="{{ $at(6, $y, 30, 6) }} text-align:left; font-size:{{ $small ? 8 : 9.5 }}pt; font-weight:bold;" class="num">{{ $value }}</div>
    <div style="{{ $thin($y + 6) }}"></div>
@endforeach
@php $boxY = 79 + count($lines) * 6.2; @endphp
@if ($r['credit'] > 0)
    <div style="{{ $at(6, $boxY, 88, 17) }} border:0.6mm solid #000;"></div>
    <div style="{{ $at(8, $boxY + 2, 84, 5) }} text-align:right;" class="cap">إلك عنا (بيرجعلك أو بينخصم من طلبك الجاي)</div>
    <div style="{{ $at(8, $boxY + 6.5, 84, 9) }} text-align:right; font-size:19pt; font-weight:bold;"><span class="num">{{ $n($r['credit']) }}</span> <span style="font-size:10pt;">ل.س</span></div>
@elseif ($r['balance'] > 0)
    <div style="{{ $at(6, $boxY, 88, 17) }} background:#000;"></div>
    <div style="{{ $at(8, $boxY + 2, 84, 5) }} text-align:right; color:#fff;" class="cap">الباقي للدفع عند الاستلام</div>
    <div style="{{ $at(8, $boxY + 6.5, 84, 9) }} text-align:right; color:#fff; font-size:19pt; font-weight:bold;"><span class="num">{{ $n($r['balance']) }}</span> <span style="font-size:10pt;">ل.س</span></div>
@else
    <div style="{{ $at(6, $boxY, 88, 17) }} border:0.6mm solid #000;"></div>
    <div style="{{ $at(8, $boxY + 4.5, 84, 9) }} text-align:right; font-family:cairoblack; font-size:16pt;">مدفوع بالكامل ✓</div>
@endif
<div style="{{ $hr(117) }}"></div>

{{-- ٥) التتبّع والشكر --}}
<div style="{{ $at(70, 119.5, 24, 24) }} text-align:right;"><barcode code="{{ $code }}" type="QR" size="0.75" error="M" disableborder="1" /></div>
<div style="{{ $at(6, 120, 62, 6) }} text-align:right; font-family:cairoblack; font-size:10pt;">شكراً لثقتك بوصلة</div>
<div style="{{ $at(6, 127, 62, 5) }} text-align:right; font-size:7.5pt;">أي ملاحظة عالطلب خبرينا خلال 24 ساعة من الاستلام</div>
<div style="{{ $at(6, 132.5, 62, 5) }} text-align:right; font-size:7.5pt;">واتساب <span class="num"><bdo dir="ltr">+963 939 052 948</bdo></span></div>
<div style="{{ $at(6, 137.5, 62, 5) }} text-align:right; font-size:7.5pt;" class="num"><bdo dir="ltr">@wasla.store.sy</bdo></div>

</body></html>
