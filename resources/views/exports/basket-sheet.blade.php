@php($n = fn ($v) => number_format((int) $v))
<html dir="rtl"><head><style>
    body { font-family: cairo; color: #16302F; font-size: 9.5pt; direction: rtl; }
    .hero { background: #016D77; color: #fff; border-radius: 4mm; padding: 4mm 6mm; }
    .hero .t { font-family: cairoblack; font-size: 18pt; }
    .hero .m { font-size: 9pt; color: #E3F4F5; }
    .stats { width: 100%; border-collapse: separate; border-spacing: 2mm; margin: 2mm -2mm 1mm; }
    .stats td { background: #E3F4F5; border-radius: 3mm; padding: 2mm 3mm; text-align: center; }
    .stats .k { font-size: 8pt; color: #5A7275; }
    .stats .v { font-family: cairoblack; font-size: 13pt; color: #013E45; }
    .stats td.hi { background: #FFF6D6; }
    table.list { width: 100%; border-collapse: collapse; margin-top: 2mm; }
    table.list th { background: #013E45; color: #fff; padding: 2mm; font-size: 8.5pt; text-align: right; }
    table.list td { border-bottom: 0.3mm solid #D7E6E7; padding: 2mm; vertical-align: top; }
    .no { font-family: mont; color: #016D77; font-size: 11pt; text-align: center; }
    .name { font-weight: bold; font-size: 11pt; }
    .ph { font-family: mont; font-size: 8.5pt; color: #5A7275; }
    .num { font-weight: bold; white-space: nowrap; }
    .bal { color: #B4232A; }
    .zero { color: #1B7F4B; }
    .pin { color: #016D77; font-weight: bold; }
    .tag { background: #FFF6D6; color: #8A5A00; border-radius: 2mm; padding: 0.4mm 2mm; font-size: 7.5pt; }
    .tag.red { background: #FDE3E4; color: #B4232A; }
    .imgs img { width: 21mm; height: 21mm; border-radius: 1.5mm; margin: 0 0 1mm 1mm; }
    .note { color: #5A7275; font-size: 8pt; }
    .chk { width: 6mm; height: 6mm; border: 0.5mm solid #016D77; border-radius: 1mm; }
    .foot { font-family: cairo; font-size: 8pt; color: #8AA5A8; text-align: center; }
</style></head><body>

<div class="hero">
    <div class="t">ورقة الفرز · {{ $basket->title }}</div>
    <div class="m">
        {{ $basket->statusLabel() }} · {{ $basket->reference }}
        @if ($basket->cartons_count) · {{ $basket->cartons_count }} كرتون @endif
        @if ($eta) · الوصول المتوقع: {{ $eta }} @endif
        · طُبعت {{ $printedAt }}
    </div>
</div>

<table class="stats"><tr>
    <td><div class="k">الزبائن</div><div class="v" style="font-family:cairoblack;font-size:13pt;color:#013E45;">{{ $summary['customers'] }}</div></td>
    <td><div class="k">القطع</div><div class="v" style="font-family:cairoblack;font-size:13pt;color:#013E45;">{{ $summary['pieces'] }}</div></td>
    <td><div class="k">المطلوب (ل.س)</div><div class="v" style="font-family:cairoblack;font-size:13pt;color:#013E45;">{{ $n($summary['due_syp']) }}</div></td>
    <td><div class="k">المدفوع (ل.س)</div><div class="v" style="font-family:cairoblack;font-size:13pt;color:#013E45;">{{ $n($summary['paid_syp']) }}</div></td>
    <td class="hi"><div class="k">الباقي (ل.س)</div><div class="v" style="font-family:cairoblack;font-size:13pt;color:#013E45;">{{ $n($summary['balance_syp']) }}</div></td>
</tr></table>

<table class="list">
    <thead><tr>
        <th style="width:8mm">#</th>
        <th style="width:42mm">الزبونة</th>
        <th>الصور</th>
        <th style="width:22mm">المطلوب</th>
        <th style="width:22mm">المدفوع</th>
        <th style="width:22mm">الباقي</th>
        <th style="width:10mm">فُرز</th>
    </tr></thead>
    <tbody>
    @foreach ($rows as $r)
        <tr>
            <td class="no">{{ $r['seq'] }}</td>
            <td>
                <div class="name">{{ $r['name'] }}</div>
                @if ($r['phone'])<div class="ph"><bdo dir="ltr">{{ $r['phone'] }}</bdo></div>@endif
                @if ($r['pickup'])<div class="pin">الاستلام: {{ $r['pickup'] }}</div>@endif
                <div>{{ $r['pieces'] }} قطعة</div>
                @if ($r['paid'] <= 0 && $r['due'] > 0)<span class="tag red">بلا عربون</span>@elseif ($r['paid'] < $r['deposit_required'])<span class="tag">العربون ناقص</span>@endif
                @if ($r['unpriced'] > 0)<br><span class="tag">{{ $r['unpriced'] }} بلا سعر</span>@endif
                @if ($r['note'])<div class="note">{{ $r['note'] }}</div>@endif
            </td>
            <td class="imgs">
                @foreach ($r['images'] as $img)<img src="{{ $img }}" width="70" height="70" style="width:19mm;height:19mm;border-radius:1.5mm;margin:0 0 1mm 1mm;">@endforeach
            </td>
            <td class="num">{{ $n($r['due']) }}</td>
            <td class="num">{{ $n($r['paid']) }}</td>
            <td class="num {{ $r['balance'] > 0 ? 'bal' : 'zero' }}">{{ $r['balance'] > 0 ? $n($r['balance']) : 'مدفوع' }}</td>
            <td><table style="border-collapse:collapse"><tr><td style="width:6mm;height:6mm;border:0.5mm solid #016D77;padding:0">&nbsp;</td></tr></table></td>
        </tr>
    @endforeach
    </tbody>
</table>

</body></html>
