import Link from "next/link";
import { Archive, ArrowDownCircle, ArrowUpCircle, PiggyBank } from "lucide-react";
import { RequirePermission } from "@/components/auth/RequirePermission";
import { FundActions } from "@/components/fund/FundForms";
import { StatCard } from "@/components/ui/StatCard";
import { ApiError } from "@/lib/api";
import { panelFetch } from "@/lib/dal";
import { formatDay, formatSyp } from "@/lib/format";

export const metadata = { title: "الصندوق" };

type Fund = {
  balance_syp: number;
  percent: number;
  totals: { in_syp: number; out_syp: number };
  to_archive: { id: number; title: string; ready: boolean }[];
  archived: { id: number; title: string; archived_at: string | null; profit_syp: number | null; share_syp: number }[];
  data: { id: number; type: string; type_label: string; amount_syp: number; balance_after_syp: number; note: string | null; basket: { id: number; title: string } | null; by: string | null; at: string | null }[];
  meta: { current_page: number; last_page: number; total: number };
};

const TYPES = [
  ["", "الكل"],
  ["basket_share", "حصص السلال"],
  ["deposit", "إضافة"],
  ["withdraw", "سحب"],
  ["adjust", "موازنة"],
] as const;

export default async function FundPage({ searchParams }: PageProps<"/fund">) {
  const sp = await searchParams;
  const type = typeof sp.type === "string" ? sp.type : "";
  const page = typeof sp.page === "string" && /^\d+$/.test(sp.page) ? sp.page : "1";
  return (
    <RequirePermission permission="fund.manage">
      <View type={type} page={page} />
    </RequirePermission>
  );
}

async function View({ type, page }: { type: string; page: string }) {
  let d: Fund;
  try {
    d = await panelFetch<Fund>(`/v1/admin/fund?page=${page}${type ? `&type=${encodeURIComponent(type)}` : ""}`);
  } catch (e) {
    return <p role="alert" className="rounded-2xl bg-red-50 p-4 font-semibold text-red-700">{e instanceof ApiError ? e.message : "تعذّر التحميل."}</p>;
  }

  return (
    <>
      <header className="mb-5">
        <h1 className="text-2xl font-extrabold text-brand-800 dark:text-brand-100">صندوق وصلة</h1>
        <p className="text-sm text-muted">{d.percent}% من ربح كل سلة وقت الأرشفة، بتأكيدك. كل حركة قيد ثابت ما بيتعدّل.</p>
      </header>

      <section aria-label="ملخص الصندوق" className="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatCard label="الرصيد" value={formatSyp(d.balance_syp)} icon={PiggyBank} tone="gold" />
        <StatCard label="دخل للصندوق" value={formatSyp(d.totals.in_syp)} icon={ArrowDownCircle} />
        <StatCard label="طلع من الصندوق" value={formatSyp(d.totals.out_syp)} icon={ArrowUpCircle} />
        <StatCard label="سلال لسا ما انأرشفت" value={String(d.to_archive.length)} icon={Archive} />
      </section>

      <div className="grid grid-cols-1 gap-6 xl:grid-cols-3">
        <section aria-labelledby="ledger" className="rounded-2xl border border-border bg-surface xl:col-span-2">
          <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border px-4 py-3">
            <h2 id="ledger" className="font-bold text-brand-800 dark:text-brand-100">الحركات ({d.meta.total})</h2>
            <nav aria-label="نوع الحركة" className="flex flex-wrap gap-1">
              {TYPES.map(([v, label]) => (
                <Link
                  key={v}
                  href={v ? `/fund?type=${v}` : "/fund"}
                  aria-current={type === v ? "page" : undefined}
                  className={`rounded-full px-3 py-1 text-xs font-bold ${type === v ? "bg-brand-600 text-white" : "bg-background text-muted hover:text-brand-600"}`}
                >
                  {label}
                </Link>
              ))}
            </nav>
          </div>
          {d.data.length === 0 ? (
            <p className="p-6 text-center text-muted">لا حركات بعد — أول حصة بتنضاف لما تأرشفي سلة.</p>
          ) : (
            <ul className="divide-y divide-border">
              {d.data.map((e) => (
                <li key={e.id} className="flex items-center gap-3 px-4 py-3">
                  <div className="min-w-0 flex-1">
                    <p className="text-sm font-semibold">
                      {e.type_label}
                      {e.basket && <> · <Link href={`/baskets/${e.basket.id}`} className="text-brand-600 hover:underline">{e.basket.title}</Link></>}
                    </p>
                    <p className="text-xs text-muted">{formatDay(e.at)}{e.by ? ` · ${e.by}` : ""}{e.note ? ` · ${e.note}` : ""}</p>
                  </div>
                  <div className="shrink-0 text-end">
                    <p className={`font-bold ${e.amount_syp < 0 ? "text-red-600" : "text-brand-600"}`} dir="ltr">
                      {e.amount_syp > 0 ? "+" : ""}{formatSyp(e.amount_syp)}
                    </p>
                    <p className="text-xs text-muted">الرصيد {formatSyp(e.balance_after_syp)}</p>
                  </div>
                </li>
              ))}
            </ul>
          )}
          {d.meta.last_page > 1 && (
            <nav aria-label="الصفحات" className="flex justify-between border-t border-border px-4 py-3 text-sm font-semibold">
              {d.meta.current_page > 1 ? <Link href={`/fund?page=${d.meta.current_page - 1}${type ? `&type=${type}` : ""}`} className="text-brand-600">→ الأحدث</Link> : <span />}
              <span className="text-muted">صفحة {d.meta.current_page} من {d.meta.last_page}</span>
              {d.meta.current_page < d.meta.last_page ? <Link href={`/fund?page=${d.meta.current_page + 1}${type ? `&type=${type}` : ""}`} className="text-brand-600">الأقدم ←</Link> : <span />}
            </nav>
          )}
        </section>

        <aside className="space-y-4">
          <section className="rounded-2xl border border-border bg-surface p-4">
            <h2 className="mb-3 font-bold text-brand-800 dark:text-brand-100">حركة جديدة</h2>
            <FundActions balance={d.balance_syp} />
          </section>

          <section className="rounded-2xl border border-border bg-surface p-4">
            <h2 className="mb-2 font-bold text-brand-800 dark:text-brand-100">بانتظار الأرشفة</h2>
            {d.to_archive.length === 0 ? (
              <p className="text-sm text-muted">ما في سلال مسكّرة لسا ما انأرشفت.</p>
            ) : (
              <ul className="space-y-1 text-sm">
                {d.to_archive.map((b) => (
                  <li key={b.id}>
                    <Link href={`/baskets/${b.id}#archive`} className="font-semibold hover:text-brand-600">{b.title}</Link>
                    {b.ready && <span className="ms-2 rounded-full bg-brand-100 px-2 py-0.5 text-xs font-bold text-brand-800">جاهزة للتسليم</span>}
                  </li>
                ))}
              </ul>
            )}
          </section>

          <section className="rounded-2xl border border-border bg-surface p-4">
            <h2 className="mb-2 font-bold text-brand-800 dark:text-brand-100">الأرشيف</h2>
            {d.archived.length === 0 ? (
              <p className="text-sm text-muted">لسا ما في سلال مؤرشفة.</p>
            ) : (
              <ul className="divide-y divide-border text-sm">
                {d.archived.map((b) => (
                  <li key={b.id} className="flex items-center justify-between gap-2 py-2">
                    <div>
                      <Link href={`/baskets/${b.id}`} className="font-semibold hover:text-brand-600">{b.title}</Link>
                      <p className="text-xs text-muted">{formatDay(b.archived_at)}</p>
                    </div>
                    <div className="text-end">
                      <p className={`font-bold ${(b.profit_syp ?? 0) < 0 ? "text-red-600" : ""}`}>ربح {formatSyp(b.profit_syp ?? 0)}</p>
                      <p className="text-xs text-muted">{b.share_syp ? `للصندوق ${formatSyp(b.share_syp)}` : "ما انضاف للصندوق"}</p>
                    </div>
                  </li>
                ))}
              </ul>
            )}
          </section>
        </aside>
      </div>
    </>
  );
}
