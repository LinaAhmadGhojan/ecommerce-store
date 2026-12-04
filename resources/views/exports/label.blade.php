@php
    /*
     * بوليصة توصيل وصلة 100×150 مم — شكل استمارة مرتّبة:
     * أقسام بعناوين (شريط أسود)، وكل معلومة بسطر إلها اسم. أبيض وأسود للطابعة الحرارية.
     */
    $bw = $bw ?? true;
    $n = fn ($v) => number_format((int) $v);
    $code = $r['parcel_code'] ?: 'W-'.$r['no'];
    $paidFull = $r['balance'] <= 0 && $r['due'] > 0;
    $brand = $bw ? '#000' : '#016D77';
    $bag = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="240 150 520 560"><path d="M385 300 C385 150 615 150 615 300" fill="none" stroke="'.$brand.'" stroke-width="50" stroke-linecap="round"/><path d="M315 285 H685 a36 36 0 0 1 36 33 L748 520 C752 560 735 590 700 600 H590 L500 700 L410 600 H300 C265 590 248 560 252 520 L279 318 a36 36 0 0 1 36 -33 Z" fill="'.$brand.'"/><path d="M408 445 L474 511 L598 377" fill="none" stroke="#fff" stroke-width="62" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    $phone = $r['phone'] ? preg_replace('/^(\d{4})(\d{3})(\d+)$/', '$1 $2 $3', $r['phone']) : '—';
    $delivery = $r['carrier'] ? 'شحن مع '.$r['carrier'] : 'توصيل وصلة';
@endphp
<html dir="rtl"><head><style>
    body { font-family: cairo; color: #000; font-size: 8pt; }
    .num { font-family: mont; }
    table { border-collapse: collapse; width: 100%; }
    .frame { border: 0.6mm solid #000; }
    .sec { background: #000; color: #fff; font-weight: bold; font-size: 7.5pt; padding: 0.9mm 2.5mm; }
    .k { width: 27mm; font-size: 7pt; padding: 0.9mm 2.5mm; border-bottom: 0.2mm solid #000; border-left: 0.2mm solid #000; vertical-align: middle; }
    .v { font-size: 10pt; font-weight: bold; padding: 0.9mm 2.5mm; border-bottom: 0.2mm solid #000; vertical-align: middle; }
</style></head><body>

<table style="border:0.6mm solid #000;">
    {{-- الرأس --}}
    <tr>
        <td style="padding:2mm 2.5mm; border-bottom:0.6mm solid #000;">
            <table>
                <tr>
                    <td style="width:12mm;"><img src="data:image/svg+xml;base64,{{ base64_encode($bag) }}" style="width:10.5mm; height:10.5mm;"></td>
                    <td>
                        <div style="font-family:cairoblack; font-size:17pt; line-height:1; color:{{ $brand }};">وصلة</div>
                        <div class="num" style="font-size:6pt;">wasla.store.sy</div>
                    </td>
                    <td style="text-align:left;">
                        <div style="font-family:cairoblack; font-size:10pt;">بوليصة توصيل</div>
                        <div style="font-size:7pt;">التاريخ: <span class="num"><bdo dir="ltr">{{ $date }}</bdo></span></div>
                    </td>
                </tr>
            </table>
        </td>
    </tr>

    {{-- الباركود --}}
    <tr>
        <td style="text-align:center; padding:2mm 2mm 1mm; border-bottom:0.6mm solid #000;">
            <barcode code="{{ $code }}" type="C128B" size="1.15" height="0.85" />
            <div class="num" style="font-size:10.5pt; font-weight:bold; letter-spacing:0.5mm;"><bdo dir="ltr">{{ $code }}</bdo></div>
        </td>
    </tr>

    {{-- معلومات المستلمة --}}
    <tr><td class="sec">معلومات المستلمة</td></tr>
    <tr>
        <td style="padding:0;">
            <table>
                <tr><td class="k">الاسم</td><td class="v" style="font-size:{{ mb_strlen($r['name']) > 22 ? 10 : 12.5 }}pt;">{{ $r['name'] }}</td></tr>
                <tr><td class="k">الهاتف</td><td class="v num" style="font-size:11.5pt;"><bdo dir="ltr">{{ $phone }}</bdo></td></tr>
            </table>
        </td>
    </tr>

    {{-- مكان الاستلام والتوصيل --}}
    <tr><td class="sec">مكان الاستلام والتوصيل</td></tr>
    <tr>
        <td style="padding:0;">
            <table>
                <tr><td class="k">نقطة الاستلام</td><td class="v" style="font-size:11.5pt;">{{ $r['pickup'] ?: 'يُحدَّد بالاتصال' }}</td></tr>
                <tr><td class="k">طريقة التوصيل</td><td class="v">{{ $delivery }}</td></tr>
                <tr><td class="k">رقم البوليصة</td><td class="v num"><bdo dir="ltr">{{ $r['waybill'] ?: '—' }}</bdo></td></tr>
                <tr><td class="k">موعد التسليم</td><td class="v">{{ $r['eta'] ?? '—' }}</td></tr>
            </table>
        </td>
    </tr>

    {{-- الدفع --}}
    <tr><td class="sec">الدفع</td></tr>
    <tr>
        <td style="padding:0;">
            <table>
                <tr><td class="k">المبلغ الكلي</td><td class="v"><span class="num">{{ $n($r['due']) }}</span> <span style="font-size:7.5pt;">ل.س</span></td></tr>
                <tr><td class="k">المدفوع</td><td class="v"><span class="num">{{ $n($r['paid']) }}</span> <span style="font-size:7.5pt;">ل.س</span></td></tr>
                <tr><td class="k">عدد القطع</td><td class="v num">{{ $r['pieces'] }}</td></tr>
            </table>
        </td>
    </tr>
    <tr>
        @if ($paidFull)
            <td style="padding:2mm 2.5mm; border-bottom:0.6mm solid #000;">
                <div style="font-size:7pt;">الباقي للتحصيل</div>
                <div style="font-family:cairoblack; font-size:16pt;">مدفوع بالكامل ✓</div>
            </td>
        @else
            <td style="padding:1.5mm 2.5mm; background:#000; color:#fff;">
                <table>
                    <tr>
                        <td style="color:#fff; font-size:8pt; font-weight:bold;">الباقي للتحصيل<br>عند التسليم</td>
                        <td style="color:#fff; text-align:left; font-size:18pt; font-weight:bold;"><span class="num">{{ $n($r['balance']) }}</span> <span style="font-size:10pt;">ل.س</span></td>
                    </tr>
                </table>
            </td>
        @endif
    </tr>

    {{-- المرجع --}}
    <tr>
        <td style="padding:1mm 2.5mm; border-top:0.6mm solid #000;">
            <table>
                <tr>
                    <td style="width:17mm;"><barcode code="{{ $code }}" type="QR" size="0.5" error="M" disableborder="1" /></td>
                    <td style="padding-right:2mm; font-size:7pt; line-height:1.5;">
                        <b>{{ $r['basket_title'] }}</b> · زبونة رقم <span class="num">{{ $r['seq'] }}</span><br>
                        للاستفسار واتساب: <span class="num"><bdo dir="ltr">+963 939 052 948</bdo></span><br>
                        امسحي الرمز لتتبّع الطلب
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>

</body></html>
