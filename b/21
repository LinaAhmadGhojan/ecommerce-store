import Link from "next/link";
import { notFound } from "next/navigation";
import { ArrowRight, CheckCircle2, Clock, Users, Wallet } from "lucide-react";
import { RequirePermission } from "@/components/auth/RequirePermission";
import { ActiveToggle, WalletActions } from "@/components/marketers/MarketerForms";
import { StatCard } from "@/components/ui/StatCard";
import { ApiError } from "@/lib/api";
import { panelFetch } from "@/lib/dal";
import { formatDay, formatSyp } from "@/lib/format";

export const metadata = { title: "محفظة مسوّقة" };

type Detail = {
  marketer: { id: number; name: string; phone: string | null; code: string; commission_percent: number; is_active: boolean; customers_count: number };
  balance: { available_syp: number; pending_syp: number; paid_syp: number; earned_syp: number };
  customers: { id: number; name: string; phone: string | null }[];
  entries: { id: number; kind: string; status: string; status_label: string; label: string; amount_syp: number; counts: boolean; balance_syp: number; order: { type: string; id: number } | null; by: string | null; note: string | null; at: string | null }[];
};

export default async function MarketerPage({ params }: PageProps<"/marketers/[id]">) {
  const { id } = await params;
  if (!/^\d+$/.test(id)) notFound();
  return (
    <RequirePermission permission="marketers.manage">
      <View id={id} />
    </RequirePermission>
  );
}

async function View({ id }: { id: string }) {
  let d: Detail;
  try {
    d = await panelFetch<Detail>(`/v1/admin/marketers/${id}`);
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) notFound();
    return <p role="alert" className="rounded-2xl bg-red-50 p-4 font-semibold text-red-700">{e instanceof ApiError ? e.message : "تعذّر التحميل."}</p>;
  }
  const m = d.marketer;
  const b = d.balance;

  return (
    <>
      <Link href="/marketers" className="mb-3 inline-flex items-center gap-1 text-sm font-semibold text-brand-600">
        <ArrowRight className="h-4 w-4" aria-hidden="true" /> كل المسوّقات
      </Link>
      <header className="mb-5">
        <h1 className="text-2xl font-extrabold text-brand-800 dark:text-brand-100">{m.name}</h1>
        <p className="text-sm text-muted">
          الكود <b dir="ltr" className="font-mono">{m.code}</b> · {m.commission_percent}% من قيمة البضاعة
          {m.phone && <> · <a href={`tel:${m.phone}`} dir="ltr" className="text-brand-600">{m.phone}</a></>}
          {!m.is_active && <span className="ms-2 rounded-full bg-red-100 px-2 py-0.5 text-xs font-bold text-red-700">موقوفة</span>}
        </p>
      </header>

      <section aria-label="المحفظة" className="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatCard label="متاح للسحب" value={formatSyp(b.available_syp)} icon={Wallet} tone="gold" />
        <StatCard label="معلّق حتى التسليم" value={formatSyp(b.pending_syp)} icon={Clock} />
        <StatCard label="سُحب حتى الآن" value={formatSyp(b.paid_syp)} icon={CheckCircle2} />
        <StatCard label="زبوناتها" value={String(m.customers_count)} icon={Users} />
      </section>

      <div className="grid grid-cols-1 gap-6 xl:grid-cols-3">
        <section aria-labelledby="ledger-title" className="rounded-2xl border border-border bg-surface xl:col-span-2">
          <h2 id="ledger-title" className="border-b border-border px-4 py-3 font-bold text-brand-800 dark:text-brand-100">كشف الحساب</h2>
          {d.entries.length === 0 ? (
            <p className="p-6 text-center text-muted">لا حركات بعد — تُسجَّل العمولة عند تسكير سلة فيها زبونة لها.</p>
          ) : (
            <ul className="divide-y divide-border">
              {d.entries.map((e) => (
                <li key={e.id} className={`flex items-center gap-3 px-4 py-3 ${e.status === "cancelled" ? "opacity-50" : ""}`}>
                  <div className="min-w-0 flex-1">
                    <p className="text-sm font-semibold">
                      {e.order ? <Link href={`/orders/${e.order.type}/${e.order.id}`} className="hover:text-brand-600">{e.label}</Link> : e.label}
                    </p>
                    <p className="text-xs text-muted">
                      {formatDay(e.at)} · {e.status_label}{e.by ? ` · ${e.by}` : ""}{e.note ? ` · ${e.note}` : ""}
                    </p>
                  </div>
                  <div className="shrink-0 text-end">
                    <p className={`font-bold ${e.amount_syp < 0 ? "text-red-600" : e.counts ? "text-brand-600" : "text-muted"}`} dir="ltr">
                      {e.amount_syp > 0 ? "+" : ""}{formatSyp(e.amount_syp)}
                    </p>
                    <p className="text-xs text-muted">الرصيد {formatSyp(e.balance_syp)}</p>
                  </div>
                </li>
              ))}
            </ul>
          )}
        </section>

        <aside className="space-y-4">
          <section className="rounded-2xl border border-border bg-surface p-4">
            <h2 className="mb-3 font-bold text-brand-800 dark:text-brand-100">السحب والتصحيح</h2>
            <WalletActions id={m.id} available={b.available_syp} />
            <p className="mt-3 text-xs text-muted">الرصيد لا يُعدّل يدوياً — أي تغيير قيد جديد بسبب واسم من أدخله.</p>
          </section>
          <section className="rounded-2xl border border-border bg-surface p-4">
            <h2 className="mb-3 font-bold text-brand-800 dark:text-brand-100">الإعداد</h2>
            <ActiveToggle id={m.id} active={m.is_active} percent={m.commission_percent} />
          </section>
          <section className="rounded-2xl border border-border bg-surface p-4">
            <h2 className="mb-2 font-bold text-brand-800 dark:text-brand-100">زبوناتها ({d.customers.length})</h2>
            {d.customers.length === 0 ? (
              <p className="text-sm text-muted">اربطي الزبونة من ملفها في «الزبائن».</p>
            ) : (
              <ul className="space-y-1 text-sm">
                {d.customers.map((c) => (
                  <li key={c.id}><Link href={`/customers/${c.id}`} className="font-semibold hover:text-brand-600">{c.name}</Link> <span className="text-muted" dir="ltr">{c.phone}</span></li>
                ))}
              </ul>
            )}
          </section>
        </aside>
      </div>
    </>
  );
}
