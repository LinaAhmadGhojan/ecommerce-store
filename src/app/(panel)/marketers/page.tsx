import Link from "next/link";
import { HeartHandshake } from "lucide-react";
import { RequirePermission } from "@/components/auth/RequirePermission";
import { NewMarketer } from "@/components/marketers/MarketerForms";
import { PageHeader } from "@/components/ui/PageHeader";
import { ApiError } from "@/lib/api";
import { panelFetch } from "@/lib/dal";
import { formatNumber, formatSyp } from "@/lib/format";

export const metadata = { title: "المسوّقات" };

type Row = {
  id: number; name: string; phone: string | null; code: string; commission_percent: number; is_active: boolean;
  customers_count: number; available_syp: number; pending_syp: number; paid_syp: number; earned_syp: number;
};

export default function MarketersPage() {
  return (
    <RequirePermission permission="marketers.manage">
      <PageHeader title="المسوّقات" subtitle="عمولة على كل طلب لزبوناتهن — كل قرش مسجّل ولا يضيع" />
      <div className="mb-4"><NewMarketer /></div>
      <List />
    </RequirePermission>
  );
}

async function List() {
  let rows: Row[];
  try {
    rows = (await panelFetch<{ data: Row[] }>("/v1/admin/marketers")).data;
  } catch (e) {
    return <p role="alert" className="rounded-2xl bg-red-50 p-4 font-semibold text-red-700">{e instanceof ApiError ? e.message : "تعذّر التحميل."}</p>;
  }

  if (rows.length === 0) {
    return (
      <div className="flex flex-col items-center rounded-2xl border border-dashed border-border bg-surface px-6 py-14 text-center">
        <HeartHandshake className="h-10 w-10 text-brand-400" aria-hidden="true" />
        <p className="mt-3 font-bold">لا مسوّقات بعد</p>
        <p className="mt-1 text-sm text-muted">أضيفي مسوّقة، ثم اربطي زبوناتها من ملف كل زبونة.</p>
      </div>
    );
  }

  return (
    <ul className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
      {rows.map((m) => (
        <li key={m.id}>
          <Link href={`/marketers/${m.id}`} className={`block h-full rounded-2xl border border-border bg-surface p-4 transition hover:border-brand-400 ${m.is_active ? "" : "opacity-60"}`}>
            <div className="flex items-start justify-between gap-2">
              <div>
                <p className="text-lg font-bold">{m.name}</p>
                <p className="text-xs text-muted">
                  <span dir="ltr" className="font-mono font-bold">{m.code}</span> · {m.commission_percent}% · {formatNumber(m.customers_count)} زبونة
                </p>
              </div>
              {!m.is_active && <span className="rounded-full bg-red-100 px-2 py-0.5 text-xs font-bold text-red-700">موقوفة</span>}
            </div>
            <dl className="mt-4 grid grid-cols-3 gap-2 border-t border-border pt-3 text-center text-sm">
              <div><dt className="text-xs text-muted">متاح</dt><dd className="font-bold text-gold-600">{formatSyp(m.available_syp)}</dd></div>
              <div><dt className="text-xs text-muted">معلّق</dt><dd className="font-bold">{formatSyp(m.pending_syp)}</dd></div>
              <div><dt className="text-xs text-muted">سُحب</dt><dd className="font-bold text-brand-600">{formatSyp(m.paid_syp)}</dd></div>
            </dl>
          </Link>
        </li>
      ))}
    </ul>
  );
}
