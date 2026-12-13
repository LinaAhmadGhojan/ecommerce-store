import Link from "next/link";
import { AlertTriangle, Banknote, CheckCircle2, ChevronLeft, Clock, PackageSearch, RefreshCw, ShoppingBasket } from "lucide-react";
import { RequirePermission } from "@/components/auth/RequirePermission";
import { PageHeader } from "@/components/ui/PageHeader";
import { StatCard } from "@/components/ui/StatCard";
import { ApiError } from "@/lib/api";
import { panelFetch } from "@/lib/dal";
import { formatNumber, formatSyp, timeAgo } from "@/lib/format";
import type { Overview } from "@/lib/overview";

export const metadata = { title: "الرئيسية" };

/** الرئيسية (D3.2): أرقام اليوم + المطلوب منك الآن + آخر الطلبات. */
export default function DashboardPage() {
  return (
    <RequirePermission permission="dashboard.view">
      <PageHeader title="الرئيسية" subtitle="نظرة سريعة على يوم وصلة" />
      <OverviewSection />
    </RequirePermission>
  );
}

async function OverviewSection() {
  let data: Overview;
  try {
    data = await panelFetch<Overview>("/v1/admin/overview");
  } catch (e) {
    return <LoadError message={e instanceof ApiError ? e.message : "تعذّر تحميل الأرقام."} />;
  }

  const { stats, todo, recent } = data;
  const today = stats.orders_today;
  const late = stats.late;

  return (
    <>
      <section aria-label="أرقام اليوم" className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        {today && (
          <StatCard
            label="طلبات اليوم"
            value={formatNumber(today.total)}
            hint={`متجر ${today.store} · روابط ${today.links} · إكسبرس ${today.express}`}
            icon={PackageSearch}
            href="/orders"
          />
        )}
        {stats.open_baskets !== null && (
          <StatCard label="سلال مفتوحة" value={formatNumber(stats.open_baskets)} icon={ShoppingBasket} href="/baskets" />
        )}
        {stats.customer_balance_syp !== null && (
          <StatCard
            label="باقٍ على الزبائن"
            value={formatSyp(stats.customer_balance_syp)}
            hint="بعد خصم الدفعات المؤكدة"
            icon={Banknote}
            tone="gold"
            href="/payments"
          />
        )}
        {late && (
          <StatCard
            label="طلبات متأخرة"
            value={formatNumber(late.total)}
            hint={late.total > 0 ? `متجر ${late.store} · روابط ${late.links} · إكسبرس ${late.express}` : "كل شيء بوقته"}
            icon={Clock}
            tone={late.total > 0 ? "alert" : "brand"}
            href="/orders?late=1"
          />
        )}
      </section>

      <div className="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-5">
        <section aria-labelledby="todo-title" className="rounded-2xl border border-border bg-surface p-5 xl:col-span-2">
          <h2 id="todo-title" className="text-lg font-bold text-brand-800 dark:text-brand-100">
            المطلوب منك الآن
          </h2>
          {todo.length === 0 ? (
            <p className="mt-4 flex items-center gap-2 text-sm text-muted">
              <CheckCircle2 className="h-5 w-5 text-brand-600" aria-hidden="true" />
              لا شيء ينتظرك الآن 🎉
            </p>
          ) : (
            <ul className="mt-3 divide-y divide-border">
              {todo.map((item) => (
                <li key={item.key}>
                  <Link
                    href={item.href}
                    className="flex min-h-12 items-center gap-3 rounded-lg px-1 py-2 hover:bg-brand-50 dark:hover:bg-white/5"
                  >
                    <span
                      className={`inline-flex h-8 min-w-8 items-center justify-center rounded-full px-2 text-sm font-bold ${
                        item.key.startsWith("late") ? "bg-red-100 text-red-700" : "bg-gold-100 text-gold-600"
                      }`}
                    >
                      {formatNumber(item.count)}
                    </span>
                    <span className="flex-1 text-[0.95rem] font-semibold">{item.label}</span>
                    <ChevronLeft className="h-4 w-4 text-muted" aria-hidden="true" />
                  </Link>
                </li>
              ))}
            </ul>
          )}
        </section>

        <section aria-labelledby="recent-title" className="rounded-2xl border border-border bg-surface p-5 xl:col-span-3">
          <h2 id="recent-title" className="text-lg font-bold text-brand-800 dark:text-brand-100">
            آخر الطلبات
          </h2>
          {recent.length === 0 ? (
            <p className="mt-4 text-sm text-muted">لا توجد طلبات بعد.</p>
          ) : (
            <ul className="mt-3 divide-y divide-border">
              {recent.map((r) => (
                <li key={`${r.type}-${r.id}`} className="flex items-center gap-3 py-3">
                  <span className="w-16 shrink-0 rounded-lg bg-brand-100 px-2 py-1 text-center text-xs font-bold text-brand-800">
                    {r.type_label}
                  </span>
                  <div className="min-w-0 flex-1">
                    <p className="truncate text-sm font-semibold">
                      {r.customer ?? "—"} <span className="font-normal text-muted" dir="ltr">{r.reference}</span>
                    </p>
                    <p className="text-xs text-muted">
                      {r.status_label} · {timeAgo(r.created_at)}
                    </p>
                  </div>
                  {r.amount_syp !== null && (
                    <span className="shrink-0 text-sm font-bold text-brand-800 dark:text-brand-100">{formatSyp(r.amount_syp)}</span>
                  )}
                </li>
              ))}
            </ul>
          )}
        </section>
      </div>

      <p className="mt-4 text-xs text-muted">تُحدَّث الأرقام كل دقيقة.</p>
    </>
  );
}

function LoadError({ message }: { message: string }) {
  return (
    <div role="alert" className="flex flex-col items-center gap-3 rounded-2xl border border-red-200 bg-red-50 px-6 py-10 text-center dark:border-red-900 dark:bg-red-950">
      <AlertTriangle className="h-8 w-8 text-red-600" aria-hidden="true" />
      <p className="font-bold text-red-800 dark:text-red-200">{message}</p>
      <Link href="/" className="inline-flex items-center gap-2 rounded-xl bg-white px-4 py-2 text-sm font-semibold text-red-700 shadow-sm hover:bg-red-100">
        <RefreshCw className="h-4 w-4" aria-hidden="true" />
        حاولي مرة أخرى
      </Link>
    </div>
  );
}
