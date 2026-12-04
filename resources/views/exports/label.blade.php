@php
    /*
     * ليبل الشحن 100×150 مم — نفس ترتيب ليبلات الشحن العالمية بالعربي:
     * الشعار ← اسم الخدمة ← رقم التتبع ← باركود عريض ← «من» / «إلى» ← المبلغ الباقي.
     * أبيض وأسود (بيطبع واضح على أي طابعة).
     */
    $n = fn ($v) => number_format((int) $v);
    $code = $r['parcel_code'] ?: 'W-'.$r['no'];
    $paidFull = $r['balance'] <= 0 && $r['due'] > 0;
    $phone = $r['phone'] ? preg_replace('/^(\d{4})(\d{3})(\d+)$/', '$1 $2 $3', $r['phone']) : null;
    $bag = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="240 150 520 560"><path d="M385 300 C385 150 615 150 615 300" fill="none" stroke="#fff" stroke-width="50" stroke-linecap="round"/><path d="M315 285 H685 a36 36 0 0 1 36 33 L748 520 C752 560 735 590 700 600 H590 L500 700 L410 600 H300 C265 590 248 560 252 520 L279 318 a36 36 0 0 1 36 -33 Z" fill="#fff"/><path d="M408 445 L474 511 L598 377" fill="none" stroke="#000" stroke-width="62" stroke-linecap="round" stroke-linejoin="round"/></svg>';
@endphp
<html dir="rtl"><head><style>
    body { font-family: cairo; color: #000; font-size: 8.5pt; }
    .num { font-family: mont; }
    table { border-collapse: collapse; width: 100%; }
    .side { width: 19mm; padding: 2mm 2.5mm; vertical-align: top; font-size: 10.5pt; font-weight: bold; border-left: 0.4mm solid #000; }
    .body { padding: 2.5mm 3mm; vertical-align: top; line-height: 1.5; }
</style></head><body>

<div style="position:absolute; left:4mm; top:4mm; width:92mm; height:143mm; border:0.6mm solid #000;"></div>
<table>
    {{-- الشعار --}}
    <tr>
        <td style="text-align:center; padding:5mm 0 2mm;">
            <table style="width:auto; margin:0 auto; background:#000; border-radius:2.5mm;">
                <tr>
                    <td style="padding:1.5mm 1mm 1.5mm 3mm;"><span style="font-family:cairoblack; font-size:15pt; color:#fff; line-height:1;">وصلة</span></td>
                    <td style="padding:1.5mm 3mm 1.5mm 1mm;"><img src="data:image/svg+xml;base64,{{ base64_encode($bag) }}" style="width:7.5mm; height:7.5mm;"></td>
                </tr>
            </table>
        </td>
    </tr>

    {{-- اسم الخدمة + التتبّع --}}
    <tr>
        <td style="text-align:center; padding:0 3mm 3mm;">
            <div style="font-family:cairoblack; font-size:17pt; line-height:1.25;">{{ $r['carrier'] ? 'شحن مع '.$r['carrier'] : 'خدمة توصيل وصلة' }}</div>
            <div style="font-size:9.5pt;">رقم التتبّع: <b class="num"><bdo dir="ltr">{{ $code }}</bdo></b></div>
            <div style="font-size:9.5pt;"><span class="num">{{ $r['pieces'] }}</span> قطعة · طرد <span class="num">1</span> من <span class="num">1</span>@if ($r['waybill']) · بوليصة <span class="num"><bdo dir="ltr">{{ $r['waybill'] }}</bdo></span>@endif</div>
        </td>
    </tr>

    {{-- إلى / من --}}
    <tr>
        <td style="padding:0; border-top:0.6mm solid #000;">
            <table>
                <tr>
                    <td class="side">إلى:</td>
                    <td class="body">
                        <div style="font-family:cairoblack; font-size:{{ mb_strlen($r['name']) > 20 ? 13 : 16 }}pt; line-height:1.2;">{{ $r['name'] }}</div>
                        <div style="font-size:12pt; font-weight:bold; line-height:1.3;">{{ $r['pickup'] ? 'الاستلام: '.$r['pickup'] : 'الاستلام: يُحدَّد بالاتصال' }}</div>
                        @if ($r['eta'])<div>موعد التسليم: {{ $r['eta'] }}</div>@endif
                        <div>الهاتف: <span class="num" style="font-size:10pt; font-weight:bold;"><bdo dir="ltr">{{ $phone ?: '—' }}</bdo></span></div>
                        @if ($r['note'])<div style="font-size:7.5pt;">ملاحظة: {{ \Illuminate\Support\Str::limit($r['note'], 50) }}</div>@endif
                    </td>
                </tr>
                <tr>
                    <td class="side" style="border-top:0.4mm solid #000;">من:</td>
                    <td class="body" style="border-top:0.4mm solid #000;">
                        <b>وصلة</b> · متجر أونلاين<br>
                        {{ $r['basket_title'] }} · زبونة رقم <span class="num">{{ $r['seq'] }}</span><br>
                        واتساب: <span class="num"><bdo dir="ltr">+963 939 052 948</bdo></span><br>
                        <span class="num"><bdo dir="ltr">@wasla.store.sy</bdo></span>
                    </td>
                </tr>
            </table>
        </td>
    </tr>

    {{-- المبلغ الباقي --}}
    <tr>
        <td style="padding:3mm 3mm 3mm; text-align:center; border-top:0.6mm solid #000;">
            @if ($paidFull)
                <div style="font-size:8.5pt;">المبلغ <span class="num">{{ $n($r['due']) }}</span> ل.س</div>
                <div style="font-family:cairoblack; font-size:17pt;">مدفوع بالكامل ✓</div>
            @else
                <div style="font-size:8.5pt;">المبلغ <span class="num">{{ $n($r['due']) }}</span> ل.س · المدفوع <span class="num">{{ $n($r['paid']) }}</span> ل.س</div>
                <table style="width:auto; margin:1.5mm auto 0; background:#000; border-radius:2mm;">
                    <tr>
                        <td style="padding:1.5mm 4mm; color:#fff; font-size:9pt; font-weight:bold;">الباقي للتحصيل</td>
                        <td style="padding:1.5mm 4mm 1.5mm 3mm; color:#fff; font-size:17pt; font-weight:bold;"><span class="num">{{ $n($r['balance']) }}</span> <span style="font-size:9pt;">ل.س</span></td>
                    </tr>
                </table>
            @endif
        </td>
    </tr>
    {{-- الباركود تحت --}}
    <tr>
        <td style="text-align:center; padding:3mm 3mm 0.5mm; border-top:0.6mm solid #000;">
            <barcode code="{{ $code }}" type="C128B" size="1.35" height="1.2" />
        </td>
    </tr>
    <tr>
        <td style="text-align:center; padding:0 0 2mm; font-size:9pt;" class="num"><bdo dir="ltr">wasla.store.sy</bdo></td>
    </tr>
</table>

</body></html>
