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

@foreach ($rows as $r)
    @if (! $loop->first)
        <div style="margin:6mm 0 0; border-top:0.6mm dashed #8AA5A8; height:1mm;"></div>
    @endif
    <table style="width:100%; border-collapse:collapse; margin-top:3mm; border:0.5mm solid #013E45; page-break-inside:avoid;">
        {{-- شريط الزبونة: لازم يبيّن من بعيد إنو هون بلّشت زبونة جديدة --}}
        <tr style="background:#013E45;">
            <td style="width:16mm; padding:2.5mm; text-align:center; background:#FFC933; font-family:mont; font-size:20pt; color:#013E45;">{{ $r['seq'] }}</td>
            <td colspan="3" style="padding:2mm 3mm; color:#fff;">
                <span style="font-family:cairoblack; font-size:17pt;">{{ $r['name'] }}</span>
                @if ($r['phone'])&nbsp;&nbsp;<span style="font-family:mont; font-size:10pt; color:#BFE3E6;"><bdo dir="ltr">{{ $r['phone'] }}</bdo></span>@endif
            </td>
            <td style="width:26mm; padding:2mm; text-align:center; color:#BFE3E6; font-size:8.5pt;">زبونة {{ $r['seq'] }} من {{ count($rows) }}</td>
            <td style="width:14mm; padding:2mm; text-align:center; color:#fff;"><div style="font-size:7.5pt;">فُرزت</div><table style="border-collapse:collapse; margin:0 auto;"><tr><td style="width:6.5mm; height:6.5mm; border:0.6mm solid #fff; padding:0;">&nbsp;</td></tr></table></td>
        </tr>
        <tr style="background:#E3F4F5;">
            <td colspan="2" style="padding:2mm 3mm;">
                <span style="font-weight:bold;">{{ $r['pieces'] }} قطعة</span>
                @if ($r['pickup']) · <span class="pin">الاستلام: {{ $r['pickup'] }}</span>@endif
                @if ($r['paid'] <= 0 && $r['due'] > 0) &nbsp;<span class="tag red">بلا عربون</span>@elseif ($r['paid'] < $r['deposit_required']) &nbsp;<span class="tag">العربون ناقص</span>@endif
                @if ($r['unpriced'] > 0) &nbsp;<span class="tag">{{ $r['unpriced'] }} بلا سعر</span>@endif
                @if ($r['note'])<br><span class="note">{{ $r['note'] }}</span>@endif
            </td>
            <td style="width:26mm; padding:2mm 1mm; text-align:center;"><div style="font-size:7.5pt; color:#5A7275;">المطلوب</div><div class="num">{{ $n($r['due']) }}</div></td>
            <td style="width:26mm; padding:2mm 1mm; text-align:center;"><div style="font-size:7.5pt; color:#5A7275;">المدفوع</div><div class="num">{{ $n($r['paid']) }}</div></td>
            <td colspan="2" style="padding:2mm 1mm; text-align:center; background:{{ $r['balance'] > 0 ? '#FFF6D6' : '#E6F6EC' }};"><div style="font-size:7.5pt; color:#5A7275;">الباقي</div><div class="num {{ $r['balance'] > 0 ? 'bal' : 'zero' }}" style="font-size:11pt;">{{ $r['balance'] > 0 ? $n($r['balance']) : 'مدفوع' }}</div></td>
        </tr>
        @if ($r['images'])
        <tr><td colspan="6" style="padding:2.5mm 1.5mm 1mm;">
            <table style="border-collapse:separate; border-spacing:2mm 0;">
            @foreach (array_chunk($r['images'], 5, true) as $line)
                <tr>
                @foreach ($line as $k => $img)
                    <td style="width:35mm; padding:0 0 2.5mm; vertical-align:top;">
                        <table style="width:35mm; border-collapse:collapse; border:0.35mm solid #C9DCDD;">
                            <tr><td style="padding:1mm; background:#fff;"><img src="{{ $img['src'] }}" style="width:33mm; height:44mm;"></td></tr>
                            <tr><td style="padding:1mm 1.5mm; background:#F4FAF9; border-top:0.35mm solid #C9DCDD;">
                                <table style="width:100%; border-collapse:collapse;"><tr>
                                    <td style="font-family:mont; font-size:9pt; color:#016D77;"><bdo dir="ltr">{{ $r['seq'] }}.{{ $k + 1 }}</bdo></td>
                                    <td style="font-size:8pt; font-weight:bold; text-align:center;">{{ $img['price'] ? $n($img['price']) : '' }}</td>
                                    <td style="width:5mm;"><table style="border-collapse:collapse;"><tr><td style="width:4mm; height:4mm; border:0.4mm solid #016D77; padding:0;">&nbsp;</td></tr></table></td>
                                </tr></table>
                            </td></tr>
                        </table>
                    </td>
                @endforeach
                </tr>
            @endforeach
            </table>
        </td></tr>
        @endif
    </table>
@endforeach

</body></html>
