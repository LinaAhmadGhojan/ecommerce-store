@php
    /*
     * ليبل الشحن 100×150 مم — أسلوب ليبلات شركات الشحن:
     * شبكة بخطوط مستقيمة، تسلسل واضح (الاسم والمبلغ أكبر شي)، باركود عريض للمسح.
     * أبيض وأسود (الطابعة الحرارية)، واللون (إن طُلب) بس للشعار.
     */
    $bw = $bw ?? true;
    $n = fn ($v) => number_format((int) $v);
    $code = $r['parcel_code'] ?: 'W-'.$r['no'];
    $paidFull = $r['balance'] <= 0 && $r['due'] > 0;
    $brand = $bw ? '#000' : '#016D77';
    $bag = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="240 150 520 560"><path d="M385 300 C385 150 615 150 615 300" fill="none" stroke="'.$brand.'" stroke-width="50" stroke-linecap="round"/><path d="M315 285 H685 a36 36 0 0 1 36 33 L748 520 C752 560 735 590 700 600 H590 L500 700 L410 600 H300 C265 590 248 560 252 520 L279 318 a36 36 0 0 1 36 -33 Z" fill="'.$brand.'"/><path d="M408 445 L474 511 L598 377" fill="none" stroke="#fff" stroke-width="62" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    $at = fn ($x, $y, $w, $h) => "position:absolute; left:{$x}mm; top:{$y}mm; width:{$w}mm; height:{$h}mm;";
    $hr = fn ($y) => "position:absolute; left:4mm; top:{$y}mm; width:92mm; height:0.45mm; background:#000;";
    $phone = $r['phone'] ? preg_replace('/^(\d{4})(\d{3})(\d+)$/', '$1 $2 $3', $r['phone']) : '—';
@endphp
<html dir="rtl"><head><style>
    body { font-family: cairo; color: #000; }
    div { direction: rtl; }
    .num { font-family: mont; }
    .cap { font-size: 6.5pt; letter-spacing: 0.1mm; }
</style></head><body>

{{-- الإطار --}}
<div style="{{ $at(4, 4, 92, 142) }} border: 0.6mm solid #000;"></div>

{{-- ١) الرأس: الهوية + نوع الشحن --}}
<div style="{{ $at(70, 6.5, 10, 10) }}"><img src="data:image/svg+xml;base64,{{ base64_encode($bag) }}" style="width:10mm; height:10mm;"></div>
<div style="{{ $at(44, 5.5, 25, 9) }} text-align:right; font-family:cairoblack; font-size:19pt; line-height:1; color:{{ $brand }};">وصلة</div>
<div style="{{ $at(44, 14, 25, 4) }} text-align:right;" class="cap">wasla.store.sy</div>
<div style="{{ $at(6, 6.5, 36, 5) }} text-align:left; font-size:7pt;">{{ $r['carrier'] ?: 'توصيل وصلة' }}</div>
<div style="{{ $at(6, 11.5, 36, 6) }} text-align:left; font-size:8pt;" class="num"><bdo dir="ltr">{{ $date }}</bdo></div>
<div style="{{ $hr(20) }}"></div>

{{-- ٢) الباركود العريض --}}
<div style="{{ $at(6, 22.5, 88, 17) }} text-align:center;"><barcode code="{{ $code }}" type="C128B" size="1.25" height="1.35" /></div>
<div style="{{ $at(6, 39.5, 88, 6) }} text-align:center; font-size:12pt; font-weight:bold; letter-spacing:0.6mm;" class="num"><bdo dir="ltr">{{ $code }}</bdo></div>
<div style="{{ $hr(47) }}"></div>

{{-- ٣) المستلمة --}}
<div style="{{ $at(6, 49, 88, 4) }} text-align:right;" class="cap">إلى · المستلمة</div>
<div style="{{ $at(6, 53, 88, 11) }} text-align:right; font-family:cairoblack; font-size:{{ mb_strlen($r['name']) > 18 ? 15 : 19 }}pt; line-height:1.1; overflow:hidden;">{{ $r['name'] }}</div>
<div style="{{ $at(6, 65, 88, 8) }} text-align:right; font-size:14pt; font-weight:bold;" class="num"><bdo dir="ltr">{{ $phone }}</bdo></div>
<div style="{{ $at(6, 74, 88, 8) }} text-align:right; font-size:12pt; font-weight:bold;">الاستلام: {{ $r['pickup'] ?: 'يُحدَّد بالاتصال' }}</div>
<div style="{{ $at(6, 82, 88, 6) }} text-align:right; font-size:8pt;">
    @if ($r['waybill'])بوليصة: <span class="num"><bdo dir="ltr">{{ $r['waybill'] }}</bdo></span>@endif
    @if ($r['note']) {{ $r['waybill'] ? ' · ' : '' }}{{ \Illuminate\Support\Str::limit($r['note'], 40) }}@endif
</div>
<div style="{{ $hr(90) }}"></div>

{{-- ٤) المبلغ للتحصيل + عدد القطع --}}
@if ($paidFull)
    <div style="{{ $at(36, 92.5, 58, 22) }} border:0.6mm solid #000;"></div>
    <div style="{{ $at(38, 94.5, 54, 5) }} text-align:right;" class="cap">الدفع</div>
    <div style="{{ $at(38, 99.5, 54, 12) }} text-align:right; font-family:cairoblack; font-size:17pt;">مدفوع بالكامل ✓</div>
@else
    <div style="{{ $at(36, 92.5, 58, 22) }} background:#000;"></div>
    <div style="{{ $at(38, 94.5, 54, 5) }} text-align:right; color:#fff;" class="cap">الباقي للتحصيل عند التسليم</div>
    <div style="{{ $at(38, 99.5, 54, 12) }} text-align:right; color:#fff; font-size:21pt; font-weight:bold;"><span class="num">{{ $n($r['balance']) }}</span> <span style="font-size:11pt;">ل.س</span></div>
@endif
<div style="{{ $at(6, 92.5, 28, 22) }} border:0.6mm solid #000;"></div>
<div style="{{ $at(7, 94.5, 26, 5) }} text-align:center;" class="cap">عدد القطع</div>
<div style="{{ $at(7, 99, 26, 13) }} text-align:center; font-size:24pt; font-weight:bold;" class="num">{{ $r['pieces'] }}</div>
<div style="{{ $hr(117) }}"></div>

{{-- ٥) التتبّع والمرجع --}}
<div style="{{ $at(70, 119.5, 24, 24) }} text-align:right;"><barcode code="{{ $code }}" type="QR" size="0.75" error="M" disableborder="1" /></div>
<div style="{{ $at(6, 120, 62, 5) }} text-align:right;" class="cap">المرجع</div>
<div style="{{ $at(6, 125, 62, 6) }} text-align:right; font-size:9pt; font-weight:bold;">{{ $r['basket_title'] }} · زبونة رقم <span class="num">{{ $r['seq'] }}</span></div>
<div style="{{ $at(6, 132, 62, 5) }} text-align:right; font-size:7pt;">مدفوع: <span class="num">{{ $n($r['paid']) }}</span> ل.س · المبلغ: <span class="num">{{ $n($r['due']) }}</span> ل.س</div>
<div style="{{ $at(6, 137.5, 62, 5) }} text-align:right; font-size:7pt;">للاستفسار <span class="num"><bdo dir="ltr">+963 939 052 948</bdo></span></div>

</body></html>
