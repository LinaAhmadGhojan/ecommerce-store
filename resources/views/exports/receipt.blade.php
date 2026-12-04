@php
    $n = fn ($v) => number_format((int) $v);
    $items = collect($r['items']);
    $count = fn (string $s) => $items->where('status', $s)->sum('qty');
    $arrived = $count('found');
    $missing = $count('missing');
    $damaged = $count('damaged');
    $total = $items->sum('qty');
    $sorted = $items->where('status', '!=', 'pending')->isNotEmpty();
    $before = $r['due'] + $r['deduct'];   // المبلغ قبل خصم الناقص

    // أبيض وأسود للطابعة الحرارية (الأساس) — أو ملوّن
    $bw = $bw ?? true;
    $c = $bw
        ? ['ink' => '#000', 'soft' => '#000', 'line' => '#000', 'head' => 'background:#fff; border:0.6mm solid #000;', 'headInk' => '#000', 'bag' => '#000', 'check' => '#fff', 'red' => '#000', 'hi' => '#fff', 'hiBorder' => 'border:0.6mm solid #000;']
        : ['ink' => '#013E45', 'soft' => '#5A7275', 'line' => '#016D77', 'head' => 'background:#016D77;', 'headInk' => '#fff', 'bag' => '#fff', 'check' => '#FFC933', 'red' => '#B4232A', 'hi' => '#FFF6D6', 'hiBorder' => ''];
    $status = ['found' => 'وصلت', 'missing' => 'ناقصة', 'damaged' => 'تالفة', 'pending' => '—'];
    $bag = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="240 150 520 560"><path d="M385 300 C385 150 615 150 615 300" fill="none" stroke="'.$c['bag'].'" stroke-width="46" stroke-linecap="round"/><path d="M315 285 H685 a36 36 0 0 1 36 33 L748 520 C752 560 735 590 700 600 H590 L500 700 L410 600 H300 C265 590 248 560 252 520 L279 318 a36 36 0 0 1 36 -33 Z" fill="'.$c['bag'].'"/><path d="M408 445 L474 511 L598 377" fill="none" stroke="'.$c['check'].'" stroke-width="60" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    // القطع بعمودين حتى يضل الوصل قصير
    $half = (int) ceil($items->count() / 2);
    $cols = [$items->slice(0, $half)->values(), $items->slice($half)->values()];
@endphp
<html dir="rtl"><head><style>
    body { font-family: cairo; color: {{ $c['ink'] }}; font-size: 8pt; direction: rtl; }
    .num { font-family: mont; }
    table { border-collapse: collapse; }
    .box { border: 0.4mm solid {{ $c['line'] }}; border-radius: 2.5mm; }
    .k { color: {{ $c['soft'] }}; font-size: 7pt; }
    .it td { padding: 0.5mm 1mm; border-bottom: 0.2mm solid {{ $bw ? '#000' : '#D7E6E7' }}; font-size: 7.5pt; }
</style></head><body>

{{-- الرأس --}}
<table style="width:100%; {{ $c['head'] }} border-radius:3mm;">
    <tr>
        <td style="padding:2mm 3mm; width:12mm;"><img src="data:image/svg+xml;base64,{{ base64_encode($bag) }}" style="width:10mm; height:10mm;"></td>
        <td style="padding:2mm 0; color:{{ $c['headInk'] }};">
            <div style="font-family:cairoblack; font-size:15pt; line-height:1.1;">وصلة</div>
            <div style="font-size:7pt;">وصل استلام · {{ $r['basket_title'] }}</div>
        </td>
        <td style="padding:2mm 3mm; text-align:left; color:{{ $c['headInk'] }}; font-size:7pt;">
            <div class="num"><bdo dir="ltr">#{{ $r['no'] }}</bdo></div>
            <div class="num"><bdo dir="ltr">{{ $date }}</bdo></div>
        </td>
    </tr>
</table>

{{-- الزبونة --}}
<table style="width:100%; margin-top:2mm;" class="box">
    <tr>
        <td style="padding:1.5mm 2.5mm;">
            <div style="font-family:cairoblack; font-size:12pt;">{{ $r['name'] }}</div>
            <div>
                @if ($r['phone'])<span class="num"><bdo dir="ltr">{{ $r['phone'] }}</bdo></span>@endif
                @if ($r['pickup']) · الاستلام: <b>{{ $r['pickup'] }}</b>@endif
            </div>
            @if ($r['carrier'] || $r['waybill'])
                <div class="k">الشحن: {{ $r['carrier'] }} @if ($r['waybill'])· <span class="num"><bdo dir="ltr">{{ $r['waybill'] }}</bdo></span>@endif</div>
            @endif
        </td>
        @if ($r['parcel_code'])
            <td style="width:19mm; padding:1mm; text-align:center;">
                <barcode code="{{ $r['parcel_code'] }}" type="QR" size="0.62" error="M" disableborder="1" />
                <div class="num" style="font-size:5.5pt;"><bdo dir="ltr">{{ $r['parcel_code'] }}</bdo></div>
            </td>
        @endif
    </tr>
</table>

{{-- القطع: عدد + قائمة مختصرة (بلا صور) --}}
<table style="width:100%; margin-top:2mm;" class="box">
    <tr>
        <td style="padding:1.5mm 2.5mm;"><span style="font-family:cairoblack; font-size:10pt;">عدد القطع: <span class="num">{{ $total }}</span></span></td>
        <td style="padding:1.5mm 2.5mm; text-align:left;">
            @if ($sorted)
                وصلت <b class="num">{{ $arrived }}</b>
                @if ($missing) · ناقصة <b class="num">{{ $missing }}</b>@endif
                @if ($damaged) · تالفة <b class="num">{{ $damaged }}</b>@endif
            @endif
        </td>
    </tr>
    <tr>
        <td colspan="2" style="padding:0 1.5mm 1.5mm;">
            <table style="width:100%;">
                <tr>
                    @foreach ($cols as $col)
                        <td style="width:50%; vertical-align:top; padding:0 0.8mm;">
                            <table style="width:100%;">
                                @foreach ($col as $it)
                                    <tr class="it">
                                        <td class="num" style="width:8mm;"><bdo dir="ltr">{{ $it['no'] }}</bdo></td>
                                        <td>قطعة{{ $it['qty'] > 1 ? ' ×'.$it['qty'] : '' }}</td>
                                        <td style="text-align:left; {{ in_array($it['status'], ['missing', 'damaged'], true) ? 'font-weight:bold; color:'.$c['red'].';' : '' }}">{{ $status[$it['status']] ?? '' }}</td>
                                    </tr>
                                @endforeach
                            </table>
                        </td>
                    @endforeach
                </tr>
            </table>
        </td>
    </tr>
</table>

{{-- المبالغ --}}
<table style="width:100%; margin-top:2mm;" class="box">
    <tr><td style="padding:1.2mm 2.5mm 0;">المبلغ الكلي</td><td style="padding:1.2mm 2.5mm 0; text-align:left;"><span class="num">{{ $n($before) }}</span> ل.س</td></tr>
    @if ($r['deduct'] > 0)
        <tr><td style="padding:0.5mm 2.5mm 0; color:{{ $c['red'] }};">خصم القطع الناقصة/التالفة</td><td style="padding:0.5mm 2.5mm 0; text-align:left; color:{{ $c['red'] }};"><span class="num">− {{ $n($r['deduct']) }}</span> ل.س</td></tr>
        <tr><td style="padding:0.5mm 2.5mm 0;"><b>المبلغ بعد الخصم</b></td><td style="padding:0.5mm 2.5mm 0; text-align:left;"><b><span class="num">{{ $n($r['due']) }}</span> ل.س</b></td></tr>
    @endif
    @foreach ($r['payments'] as $p)
        <tr><td style="padding:0.5mm 2.5mm 0;" class="k">دفعة {{ $p['date'] }} · {{ $p['method'] }}</td><td style="padding:0.5mm 2.5mm 0; text-align:left;" class="k"><span class="num">− {{ $n($p['amount']) }}</span></td></tr>
    @endforeach
    <tr>
        <td colspan="2" style="padding:1.5mm;">
            <table style="width:100%; background:{{ $c['hi'] }}; {{ $c['hiBorder'] }} border-radius:2mm;">
                <tr>
                    <td style="padding:1.5mm 2mm; font-family:cairoblack; font-size:10pt;">
                        {{ $r['credit'] > 0 ? 'إلك عنا' : ($r['balance'] > 0 ? 'الباقي عند الاستلام' : 'مدفوع بالكامل') }}
                    </td>
                    <td style="padding:1.5mm 2mm; text-align:left; font-family:cairoblack; font-size:12pt;">
                        @if ($r['credit'] > 0)<span class="num">{{ $n($r['credit']) }}</span> ل.س @elseif ($r['balance'] > 0)<span class="num">{{ $n($r['balance']) }}</span> ل.س @else ✓ @endif
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>

@if ($r['note'])
    <div style="margin-top:1.5mm;" class="k">ملاحظة: {{ $r['note'] }}</div>
@endif

<div style="margin-top:2mm; text-align:center; font-size:7pt;" class="k">
    شكراً لثقتك بوصلة · للاستفسار: <span class="num"><bdo dir="ltr">+963 939 052 948</bdo></span><br>
    أي ملاحظة عالطلب خبرينا خلال 24 ساعة من الاستلام · <span class="num"><bdo dir="ltr">@wasla.store.sy</bdo></span>
</div>

</body></html>
