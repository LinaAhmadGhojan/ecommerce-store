@php
    // نفس قياسات مولّد الليبل (كانفاس 812×1218 بكسل = 100×150 مم)
    $mm = fn ($px) => round($px * 100 / 812, 2).'mm';
    $pt = fn ($px) => round($px * 0.3488, 1).'pt';
    $n = fn ($v) => number_format((int) $v);
    // المبلغ بالحكي متل الليبل الأصلي: 1427000 ← «مليون و 427 الف»
    $words = function ($v) {
        $v = (int) round((float) $v);
        if ($v <= 0) {
            return '';
        }
        $m = intdiv($v, 1000000);
        $k = intdiv($v % 1000000, 1000);
        $u = $v % 1000;
        $parts = [];
        if ($m) { $parts[] = $m === 1 ? 'مليون' : $m.' مليون'; }
        if ($k) { $parts[] = $k === 1 ? 'الف' : $k.' الف'; }
        if ($u) { $parts[] = (string) $u; }

        return implode(' و ', $parts);
    };
    // «درعا-جاسم» ← المحافظة «درعا» والعنوان كامل
    $pickup = trim((string) $r['pickup']);
    $governorate = $pickup !== '' ? trim(preg_split('/\s*[-–،,]\s*/u', $pickup)[0]) : '';
    $ship = trim(($r['carrier'] ?? '').($r['waybill'] ? ' · '.$r['waybill'] : ''), ' ·');
    $full = $r['balance'] <= 0 && $r['due'] > 0;
    // أبيض وأسود للطابعة الحرارية (الأساس) — أو ملوّن متل المولّد
    $bw = $bw ?? false;
    $c = $bw
        ? ['page' => '#fff', 'ink' => '#000', 'line' => '#000', 'head' => 'background: #fff; border: '.$mm(6).' solid #000;', 'headInk' => '#000', 'bagFill' => '#000', 'bagCheck' => '#fff', 'smile' => '#000',
           'chip' => '#000', 'chipInk' => '#fff', 'hi' => '', 'foot' => 'background: #fff; border: '.$mm(6).' solid #000;', 'footInk' => '#000', 'qr' => '#000']
        : ['page' => '#F7FCFB', 'ink' => '#013E45', 'line' => '#016D77', 'head' => 'background: linear-gradient(135deg, #12A0AB 0%, #016D77 55%, #013E45 100%);', 'headInk' => '#fff', 'bagFill' => '#fff', 'bagCheck' => '#FFC933', 'smile' => '#FFC933',
           'chip' => '#FFC933', 'chipInk' => '#013E45', 'hi' => 'background: #FFEEB9;', 'foot' => 'background: #016D77;', 'footInk' => '#fff', 'qr' => '#016D77'];

    // الابتسامة الصفراء تحت «وصلة» — من الشعار المعتمد
    $smile = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 18"><path d="M5 5 Q58 19 113 5" fill="none" stroke="'.$c['smile'].'" stroke-width="5" stroke-linecap="round"/></svg>';
    $bag = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="240 150 520 560"><path d="M385 300 C385 150 615 150 615 300" fill="none" stroke="'.$c['bagFill'].'" stroke-width="46" stroke-linecap="round"/><path d="M315 285 H685 a36 36 0 0 1 36 33 L748 520 C752 560 735 590 700 600 H590 L500 700 L410 600 H300 C265 590 248 560 252 520 L279 318 a36 36 0 0 1 36 -33 Z" fill="'.$c['bagFill'].'"/><path d="M408 445 L474 511 L598 377" fill="none" stroke="'.$c['bagCheck'].'" stroke-width="60" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    $cells = '';
    foreach ($qr as $y => $line) {
        foreach (str_split($line) as $x => $bit) {
            if ($bit === '1') { $cells .= "<rect x=\"$x\" y=\"$y\" width=\"1.02\" height=\"1.02\"/>"; }
        }
    }
    $qrSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.count($qr).' '.count($qr).'" fill="'.$c['qr'].'">'.$cells.'</svg>';
    $tick = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 38 38"><rect width="38" height="38" rx="9" fill="'.$c['line'].'"/><path d="M7 19 L16 28 L30 9" fill="none" stroke="#fff" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    $box = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 38 38"><rect x="2" y="2" width="34" height="34" rx="8" fill="none" stroke="'.$c['line'].'" stroke-width="4"/></svg>';
    $uri = fn ($svg) => 'data:image/svg+xml;base64,'.base64_encode($svg);

    $rows = [
        ['الاسم', $r['name'], false],
        ['الهاتف', $r['phone'], true],
        ['المحافظة', $governorate, false],
        ['العنوان', $pickup, false],
        ['ملاحظات', trim(implode(' · ', array_filter([$r['note'], $ship]))), false],
    ];
    $abs = fn ($x, $y, $w, $h) => "position:absolute;left:{$mm($x)};top:{$mm($y)};width:{$mm($w)};height:{$mm($h)};";
@endphp
<html dir="rtl"><head><style>
    body { font-family: cairo; color: {{ $c['ink'] }}; background: {{ $c['page'] }}; }
    div { direction: rtl; }
    .num { font-family: mont; direction: ltr; }
</style></head><body>

{{-- الرأس --}}
<div style="{{ $abs(30, 30, 752, 140) }} border-radius: {{ $mm(26) }}; {!! $c['head'] !!}"></div>
<div style="{{ $abs(655, 52, 95, 100) }}"><img src="{{ $uri($bag) }}" style="width: {{ $mm(95) }}; height: {{ $mm(100) }};"></div>
<div style="{{ $abs(420, 40, 216, 120) }} text-align: right; font-family: cairoblack; font-size: {{ $pt(88) }}; color: {{ $c['headInk'] }}; line-height: 1.1;">وصلة</div>
<div style="{{ $abs(440, 116, 170, 24) }}"><img src="{{ $uri($smile) }}" style="width: {{ $mm(170) }}; height: {{ $mm(24) }};"></div>
<div style="{{ $abs(62, 70, 300, 34) }} text-align: left; color: {{ $c['headInk'] }}; font-size: {{ $pt(25) }};" class="num"><bdo dir="ltr">@wasla.store.sy</bdo></div>
<div style="{{ $abs(62, 104, 300, 34) }} text-align: left; color: {{ $c['headInk'] }}; font-size: {{ $pt(25) }};" class="num"><bdo dir="ltr">+963 939 052 948</bdo></div>

{{-- رقم الطلب والتاريخ --}}
{{-- رقم الطلب والتاريخ: كل قيمة فوق خط متل الفورم --}}
<div style="{{ $abs(600, 188, 182, 50) }} text-align: right; font-family: cairoblack; font-size: {{ $pt(34) }};">رقم الطلب:</div>
<div style="{{ $abs(352, 192, 240, 44) }} text-align: right; padding-right: {{ $mm(10) }}; font-family: mont; font-weight: bold; font-size: {{ $pt(30) }};"><bdo dir="ltr">{{ $r['no'] }}</bdo></div>
<div style="{{ $abs(352, 236, 240, 3) }} background: {{ $c['line'] }};"></div>
<div style="{{ $abs(214, 188, 130, 50) }} text-align: right; font-family: cairoblack; font-size: {{ $pt(34) }};">التاريخ:</div>
<div style="{{ $abs(30, 196, 180, 40) }} text-align: center; font-family: mont; font-weight: bold; font-size: {{ $pt(24) }};"><bdo dir="ltr">{{ $date }}</bdo></div>
<div style="{{ $abs(30, 236, 180, 3) }} background: {{ $c['line'] }};"></div>

{{-- المستلمة --}}
<div style="{{ $abs(30, 258, 752, 454) }} background: #fff; border: {{ $mm(5) }} solid {{ $c['line'] }}; border-radius: {{ $mm(26) }};"></div>
<div style="{{ $abs(350, 278, 399, 62) }} background: {{ $c['chip'] }}; color: {{ $c['chipInk'] }}; border-radius: {{ $mm(14) }}; text-align: center; font-family: cairoblack; font-size: {{ $pt(37) }}; line-height: 1.5;">إلى: المستلمة / المستلم</div>
@foreach ($rows as $i => [$label, $value, $isNum])
    @php($top = 340 + $i * 70)
    <div style="{{ $abs(600, $top + 8, 149, 56) }} text-align: right; font-family: cairoblack; font-size: {{ $pt(32) }};">{{ $label }}</div>
    <div style="{{ $abs(63, $top + 6, 524, 54) }} text-align: right; font-weight: bold; font-size: {{ $pt(mb_strlen((string) $value) > 28 ? 24 : 32) }}; overflow: hidden;" @class(['num' => $isNum])>@if ($isNum)<bdo dir="ltr">{{ $value }}</bdo>@else{{ $value }}@endif</div>
    <div style="{{ $abs(63, $top + 62, 524, 3) }} background: {{ $c['line'] }};"></div>
@endforeach

{{-- المبلغ --}}
<div style="{{ $abs(30, 728, 752, 194) }} background: #fff; border: {{ $mm(5) }} solid {{ $c['line'] }}; border-radius: {{ $mm(26) }};"></div>
@foreach ([['المبلغ الكلي', $r['due']], ['المدفوع', $r['paid']]] as $i => [$label, $amount])
    @php($right = 749 - $i * 351)
    <div style="{{ $abs($right - 335, 742, 335, 44) }} text-align: right; font-family: cairoblack; font-size: {{ $pt(30) }};">{{ $label }}</div>
    @php($say = $words($amount))
    <div style="{{ $abs($right - 335, 790, 335, 58) }} border: {{ $mm($i === 0 ? 4 : 3) }} solid {{ $c['line'] }}; border-radius: {{ $mm(14) }}; {{ $i === 0 ? $c['hi'] : '' }} text-align: center; font-family: cairoblack; font-size: {{ $pt(mb_strlen($say) > 18 ? 24 : 30) }}; line-height: {{ mb_strlen($say) > 18 ? 1.8 : 1.45 }};">{{ $say !== '' ? $say : 'ل.س' }}</div>
@endforeach
<div style="{{ $abs(711, 868, 38, 38) }}"><img src="{{ $uri($full ? $tick : $box) }}" style="width: {{ $mm(38) }}; height: {{ $mm(38) }};"></div>
<div style="{{ $abs(470, 860, 230, 50) }} text-align: right; font-family: cairoblack; font-size: {{ $pt(34) }};">مدفوع كامل</div>
<div style="{{ $abs(368, 868, 38, 38) }}"><img src="{{ $uri($full ? $box : $tick) }}" style="width: {{ $mm(38) }}; height: {{ $mm(38) }};"></div>
<div style="{{ $abs(40, 860, 316, 50) }} text-align: right; font-family: cairoblack; font-size: {{ $pt(34) }};">دفع عند الاستلام</div>

{{-- الفوتر --}}
<div style="{{ $abs(30, 940, 752, 248) }} {!! $c['foot'] !!} border-radius: {{ $mm(26) }};"></div>
<div style="{{ $abs(62, 970, 188, 188) }} background: #fff; border-radius: {{ $mm(16) }};{{ $bw ? ' border: '.$mm(3).' solid #000;' : '' }}"></div>
@if ($r['parcel_code'])
    {{-- رمز الطرد: بيمسحه المندوب والمستودع --}}
    <div style="{{ $abs(70, 974, 172, 150) }} text-align: center;"><barcode code="{{ $r['parcel_code'] }}" type="QR" size="1.05" error="M" disableborder="1" /></div>
    <div style="{{ $abs(62, 1124, 188, 30) }} text-align: center; font-family: mont; font-size: {{ $pt(19) }}; color: {{ $c['ink'] }};"><bdo dir="ltr">{{ $r['parcel_code'] }}</bdo></div>
@else
    <div style="{{ $abs(74, 982, 164, 164) }}"><img src="{{ $uri($qrSvg) }}" style="width: {{ $mm(164) }}; height: {{ $mm(164) }};"></div>
@endif
<div style="{{ $abs(270, 985, 480, 60) }} text-align: right; color: {{ $c['footInk'] }}; font-family: cairoblack; font-size: {{ $pt(44) }};">شكراً لثقتك بوصلة</div>
<div style="{{ $abs(270, 1045, 480, 42) }} text-align: right; color: {{ $c['footInk'] }}; font-weight: bold; font-size: {{ $pt(27) }};">صوّري طلبك وعملي منشن</div>
<div style="{{ $abs(270, 1088, 480, 40) }} text-align: right; color: {{ $c['footInk'] }}; font-size: {{ $pt(28) }};" class="num"><bdo dir="ltr">@wasla.store.sy</bdo></div>
<div style="{{ $abs(270, 1128, 480, 42) }} text-align: right; color: {{ $c['footInk'] }}; font-weight: bold; font-size: {{ $pt(27) }};">فيسبوك: وصلة شي ان</div>

</body></html>
