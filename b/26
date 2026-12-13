import Link from "next/link";
import { Banknote, CheckCircle2, Clock, XCircle } from "lucide-react";
import { RequirePermission } from "@/components/auth/RequirePermission";
import { PaymentCard, type PaymentRow } from "@/components/payments/PaymentCard";
import { PageHeader } from "@/components/ui/PageHeader";
import { StatCard } from "@/components/ui/StatCard";
import { ApiError, mediaUrl } from "@/lib/api";
import { panelFetch } from "@/lib/dal";
import { formatDay, formatNumber, formatSyp } from "@/lib/format";

export const metadata = { title: "المدفوعات" };

const TABS = [
  { key: "submitted", label: "بانتظار التأكيد" },
  { key: "confirmed", label: "المؤكدة" },
  { key: "rejected", label: "المرفوضة" },
  { key: "all", label: "الكل" },
] as const;

type Daily = {
  date: string;
  confirmed_total_syp: number;
  confirmed_count: number;
  by_method: { method: string; label: string; count: number; amount_syp: number }[];
  rejected_count: number;
  waiting_count: number;
};

export default async function PaymentsPage({ searchParams }: PageProps<"/payments">) {
  const sp = (await searchParams) as Record<string, string | undefined>;
  const status = TABS.some((t) => t.key === sp.status) ? (sp.status as string) : "submitted";
  const date = sp.date && /^\d{4}-\d{2}-\d{2}$/.test(sp.date) ? sp.date : undefined;
  const page = sp.page && /^\d+$/.test(sp.page) ? sp.page : "1";

  return (
    <RequirePermission permission="payments.manage">
      <PageHeader title="المدفوعات" subtitle="تأكيد إيصالات شام كاش والدفعات — والتقرير اليومي" />
      <Content status={status} date={date} page={page} />
    </RequirePermission>
  );
}

async function Content({ status, date, page }: { status: string; date?: string; page: string }) {
  const q = new URLSearchParams({ status, page });
  if (date) q.set("date", date);

  let list: { data: PaymentRow[]; meta: { page: number; last_page: number; total: number } };
  let daily: Daily;
  try {
    [list, daily] = await Promise.all([
      panelFetch<typeof list>(`/v1/admin/payments?${q}`),
      panelFetch<Daily>(`/v1/admin/payments/daily${date ? `?date=${date}` : ""}`),
    ]);
  } catch (e) {
    return <p role="alert" className="rounded-2xl bg-red-50 p-4 font-semibold text-red-700">{e instanceof ApiError ? e.message : "تعذّر تحميل المدفوعات."}</p>;
  }
  list.data.forEach((p) => (p.receipt_url = mediaUrl(p.receipt_url)));

  return (
    <>
      {/* التقرير اليومي */}
      <section aria-labelledby="daily-title" className="mb-6">
        <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
          <h2 id="daily-title" className="font-bold text-brand-800 dark:text-brand-100">
            تقرير {date ? formatDay(date) : "اليوم"}
          </h2>
          <form action="/payments" className="flex items-center gap-2">
            <input type="hidden" name="status" value={status} />
            <label htmlFor="date" className="text-sm text-muted">يوم آخر:</label>
            <input id="date" name="date" type="date" defaultValue={date ?? daily.date} className="h-10 rounded-xl border border-border bg-surface px-2" />
            <button type="submit" className="h-10 rounded-xl border border-border px-3 text-sm font-semibold">عرض</button>
          </form>
        </div>
        <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
          <StatCard label="المستلم" value={formatSyp(daily.confirmed_total_syp)} hint={`${daily.confirmed_count} دفعة`} icon={Banknote} tone="gold" />
          <StatCard label="بانتظار التأكيد" value={formatNumber(daily.waiting_count)} icon={Clock} tone={daily.waiting_count > 0 ? "alert" : "brand"} href="/payments" />
          <StatCard label="مرفوضة" value={formatNumber(daily.rejected_count)} icon={XCircle} />
          <StatCard
            label="منها شام كاش"
            value={formatSyp(daily.by_method.find((m) => m.method === "sham_cash")?.amount_syp ?? 0)}
            hint={
              daily.by_method
                .filter((m) => m.method !== "sham_cash")
                .map((m) => `${m.label} ${formatSyp(m.amount_syp)}`)
                .join(" · ") || "لا طرق أخرى"
            }
            icon={CheckCircle2}
          />
        </div>
      </section>

      <nav aria-label="حالة الدفعات" className="mb-4 flex gap-1 overflow-x-auto rounded-xl bg-surface p-1 ring-1 ring-border">
        {TABS.map((t) => (
          <Link
            key={t.key}
            href={`/payments?status=${t.key}${date ? `&date=${date}` : ""}`}
            aria-current={status === t.key ? "page" : undefined}
            className={`whitespace-nowrap rounded-lg px-3 py-2 text-sm font-semibold ${status === t.key ? "bg-brand-600 text-white" : "text-muted hover:bg-brand-50 dark:hover:bg-white/5"}`}
          >
            {t.label}
          </Link>
        ))}
      </nav>

      {list.data.length === 0 ? (
        <div className="flex flex-col items-center rounded-2xl border border-dashed border-border bg-surface px-6 py-14 text-center">
          <CheckCircle2 className="h-10 w-10 text-brand-400" aria-hidden="true" />
          <p className="mt-3 font-bold">{status === "submitted" ? "لا دفعات تنتظرك 🎉" : "لا دفعات هنا"}</p>
        </div>
      ) : (
        <ul className="grid grid-cols-1 gap-3 lg:grid-cols-2">
          {list.data.map((p) => (
            <PaymentCard key={`${p.kind}-${p.id}`} p={p} />
          ))}
        </ul>
      )}

      {list.meta.last_page > 1 && (
        <nav aria-label="الصفحات" className="mt-4 flex items-center justify-center gap-3 text-sm">
          {list.meta.page > 1 && <Link href={`/payments?status=${status}&page=${list.meta.page - 1}`} className="rounded-xl border border-border px-3 py-2 font-semibold">السابقة</Link>}
          <span className="text-muted">صفحة {list.meta.page} من {list.meta.last_page}</span>
          {list.meta.page < list.meta.last_page && <Link href={`/payments?status=${status}&page=${list.meta.page + 1}`} className="rounded-xl border border-border px-3 py-2 font-semibold">التالية</Link>}
        </nav>
      )}
    </>
  );
}
