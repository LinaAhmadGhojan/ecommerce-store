import Link from "next/link";
import { AlertTriangle, CalendarDays, ShoppingBasket, Truck, Users } from "lucide-react";
import { RequirePermission } from "@/components/auth/RequirePermission";
import { NewBasketForm } from "@/components/baskets/NewBasketForm";
import { PageHeader } from "@/components/ui/PageHeader";
import { ApiError } from "@/lib/api";
import type { BasketListItem } from "@/lib/baskets";
import { panelFetch } from "@/lib/dal";
import { formatDay, formatNumber, formatRange, formatSyp } from "@/lib/format";

export const metadata = { title: "السلال" };

const TABS = [
  { key: "active", label: "الحالية" },
  { key: "open", label: "المفتوحة" },
  { key: "closed", label: "المُسكّرة" },
  { key: "all", label: "الكل" },
] as const;

export default async function BasketsPage({ searchParams }: PageProps<"/baskets">) {
  const { status } = await searchParams;
  const tab = TABS.some((t) => t.key === status) ? (status as string) : "active";

  const today = new Date();
  const iso = (d: Date) => d.toISOString().slice(0, 10);
  const inWeek = new Date(today.getTime() + 7 * 86400000);

  // آخر سعر للدرهم (من الإعدادات) يُعبّأ مسبقاً بنموذج السلة الجديدة — والموظفة تعدّله وتثبّته
  let rate: number | null = null;
  try {
    rate = (await panelFetch<{ current_exchange_rate: number }>("/v1/admin/baskets?status=open")).current_exchange_rate ?? null;
  } catch {
    rate = null;
  }

  return (
    <RequirePermission permission="baskets.manage">
      <PageHeader title="السلال" subtitle="كل طلبية شي إن: زبائنها وقطعها ودفعاتها في مكان واحد" />

      <div className="mb-5 flex flex-wrap items-start justify-between gap-3">
        <nav aria-label="تصفية السلال" className="flex gap-1 rounded-xl bg-surface p-1 ring-1 ring-border">
          {TABS.map((t) => (
            <Link
              key={t.key}
              href={t.key === "active" ? "/baskets" : `/baskets?status=${t.key}`}
              aria-current={tab === t.key ? "page" : undefined}
              className={`rounded-lg px-3 py-2 text-sm font-semibold ${
                tab === t.key ? "bg-brand-600 text-white" : "text-muted hover:bg-brand-50 dark:hover:bg-white/5"
              }`}
            >
              {t.label}
            </Link>
          ))}
        </nav>
        <NewBasketForm today={iso(today)} inWeek={iso(inWeek)} rate={rate} />
      </div>

      <BasketList status={tab} />
    </RequirePermission>
  );
}

async function BasketList({ status }: { status: string }) {
  let baskets: BasketListItem[];
  try {
    baskets = (await panelFetch<{ data: BasketListItem[] }>(`/v1/admin/baskets?status=${status}`)).data;
  } catch (e) {
    return <p role="alert" className="rounded-2xl bg-red-50 p-4 font-semibold text-red-700">{e instanceof ApiError ? e.message : "تعذّر تحميل السلال."}</p>;
  }

  if (baskets.length === 0) {
    return (
      <div className="flex flex-col items-center rounded-2xl border border-dashed border-border bg-surface px-6 py-14 text-center">
        <ShoppingBasket className="h-10 w-10 text-brand-400" aria-hidden="true" />
        <p className="mt-3 font-bold">لا توجد سلال هنا بعد</p>
        <p className="mt-1 text-sm text-muted">ابدئي بـ«سلة جديدة» ثم أضيفي الزبائن وقطعهن.</p>
      </div>
    );
  }

  return (
    <ul className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
      {baskets.map((b) => (
        <li key={b.id}>
          <Link
            href={`/baskets/${b.id}`}
            className="block h-full rounded-2xl border border-border bg-surface p-4 transition hover:border-brand-400 hover:shadow-sm"
          >
            <div className="flex items-start justify-between gap-2">
              <div className="min-w-0">
                <p className="truncate text-lg font-bold text-brand-800 dark:text-brand-100">{b.title}</p>
                <p className="text-xs text-muted" dir="ltr">{b.reference}</p>
              </div>
              <StatusChip b={b} />
            </div>

            <p className="mt-3 flex items-center gap-2 text-sm text-muted">
              <CalendarDays className="h-4 w-4" aria-hidden="true" />
              {formatDay(b.starts_at)} ← {formatDay(b.ends_at)}
            </p>
            {!b.is_open && b.stage_label && (
              <p className="mt-1 flex items-center gap-2 text-sm text-muted">
                <Truck className="h-4 w-4" aria-hidden="true" />
                {b.stage_label} · التسليم {formatRange(b.eta_from, b.eta_to)}
              </p>
            )}

            <dl className="mt-4 grid grid-cols-3 gap-2 border-t border-border pt-3 text-center">
              <div>
                <dt className="text-xs text-muted">زبائن</dt>
                <dd className="flex items-center justify-center gap-1 font-bold">
                  <Users className="h-4 w-4 text-brand-400" aria-hidden="true" />
                  {formatNumber(b.summary.customers)}
                </dd>
              </div>
              <div>
                <dt className="text-xs text-muted">المطلوب</dt>
                <dd className="font-bold">{formatSyp(b.summary.due_syp)}</dd>
              </div>
              <div>
                <dt className="text-xs text-muted">الباقي</dt>
                <dd className={`font-bold ${b.summary.balance_syp > 0 ? "text-gold-600" : "text-brand-600"}`}>{formatSyp(b.summary.balance_syp)}</dd>
              </div>
            </dl>
          </Link>
        </li>
      ))}
    </ul>
  );
}

function StatusChip({ b }: { b: BasketListItem }) {
  if (b.is_overdue) {
    return (
      <span className="inline-flex shrink-0 items-center gap-1 rounded-full bg-red-100 px-2 py-1 text-xs font-bold text-red-700">
        <AlertTriangle className="h-3.5 w-3.5" aria-hidden="true" />
        انتهى موعدها
      </span>
    );
  }
  return (
    <span
      className={`shrink-0 rounded-full px-2 py-1 text-xs font-bold ${
        b.is_open ? "bg-gold-100 text-gold-600" : "bg-brand-100 text-brand-800"
      }`}
    >
      {b.is_open ? "مفتوحة" : b.archived_at ? "مؤرشفة" : b.status_label}
    </span>
  );
}
