import Link from "next/link";
import { notFound } from "next/navigation";
import { AlertTriangle, ArrowRight, Banknote, Coins, FileText, Package, PackageCheck, Receipt, Tags, Users, Wallet } from "lucide-react";
import { RequirePermission } from "@/components/auth/RequirePermission";
import { AddCustomerForm } from "@/components/baskets/AddCustomerForm";
import { CartonsForm } from "@/components/baskets/CartonsForm";
import { CloseBasket } from "@/components/baskets/CloseBasket";
import { CustomerCard } from "@/components/baskets/CustomerCard";
import { StagePanel } from "@/components/baskets/StagePanel";
import { ArchivePanel, type ArchivePreview } from "@/components/fund/FundForms";
import { StatCard } from "@/components/ui/StatCard";
import { ApiError, mediaUrl } from "@/lib/api";
import type { BasketDetail } from "@/lib/baskets";
import { getCurrentUser, panelFetch } from "@/lib/dal";
import { formatAed, formatDay, formatNumber, formatSyp } from "@/lib/format";

export const metadata = { title: "السلة" };

export default async function BasketPage({ params }: PageProps<"/baskets/[id]">) {
  const { id } = await params;
  if (!/^\d+$/.test(id)) notFound();

  return (
    <RequirePermission permission="baskets.manage">
      <BasketView id={Number(id)} />
    </RequirePermission>
  );
}

async function BasketView({ id }: { id: number }) {
  let d: BasketDetail;
  try {
    d = await panelFetch<BasketDetail>(`/v1/admin/baskets/${id}`);
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) notFound();
    return <p role="alert" className="rounded-2xl bg-red-50 p-4 font-semibold text-red-700">{e instanceof ApiError ? e.message : "تعذّر تحميل السلة."}</p>;
  }

  // روابط الصور على عنوان الـ API الفعلي
  d.customers.forEach((c) => c.items.forEach((it) => (it.image_url = mediaUrl(it.image_url))));

  const { basket: b, summary: s } = d;

  // الأرشفة والربح: للمديرة، وبس بعد التسكير
  const me = await getCurrentUser();
  const canFund = !!me?.permissions.includes("fund.manage");
  const archive = canFund && !b.is_open ? await panelFetch<ArchivePreview>(`/v1/admin/baskets/${b.id}/archive`).catch(() => null) : null;

  return (
    <>
      <Link href="/baskets" className="mb-3 inline-flex items-center gap-1 text-sm font-semibold text-brand-600">
        <ArrowRight className="h-4 w-4" aria-hidden="true" />
        كل السلال
      </Link>

      <header className="mb-5 flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-2xl font-extrabold text-brand-800 dark:text-brand-100">{b.title}</h1>
          <p className="text-sm text-muted">
            <span dir="ltr">{b.reference}</span> · {formatDay(b.starts_at)} ← {formatDay(b.ends_at)} · الصرف {formatNumber(b.exchange_rate)} ل.س/د.إ
          </p>
          <p className="mt-1">
            <span className={`rounded-full px-2 py-1 text-xs font-bold ${b.is_open ? "bg-gold-100 text-gold-600" : "bg-brand-100 text-brand-800"}`}>
              {b.is_open ? "مفتوحة" : b.archived_at ? "مؤرشفة 🗄️" : `${b.status_label}${b.closed_by ? ` · ${b.closed_by}` : ""}`}
            </span>
            {b.is_overdue && (
              <span className="ms-2 inline-flex items-center gap-1 rounded-full bg-red-100 px-2 py-1 text-xs font-bold text-red-700">
                <AlertTriangle className="h-3.5 w-3.5" aria-hidden="true" />
                انتهى موعدها — حان التسكير
              </span>
            )}
          </p>
        </div>
        {b.is_open ? (
          <CloseBasket basketId={b.id} summary={s} />
        ) : (
          <Link href={`/baskets/${b.id}/sort`} className="inline-flex min-h-11 items-center gap-2 rounded-xl bg-gold-400 px-4 font-bold text-brand-900 hover:bg-gold-600 hover:text-white">
            <PackageCheck className="h-5 w-5" aria-hidden="true" /> شاشة الفرز
          </Link>
        )}
      </header>

      {/* الأرقام الستة */}
      <section aria-label="ملخص السلة" className="grid grid-cols-2 gap-3 lg:grid-cols-3 xl:grid-cols-6">
        <StatCard label="الزبائن" value={formatNumber(s.customers)} icon={Users} />
        <StatCard label="القطع" value={formatNumber(s.pieces)} hint={s.cartons_count ? `${s.cartons_count} كرتون` : "الكراتين لم تُدخل"} icon={Package} />
        <StatCard
          label="طلبية شي إن"
          value={formatAed(s.total_aed)}
          hint={`شحن ${formatAed(s.shipping_aed)} · ≈ ${formatSyp(s.cost_syp)}`}
          icon={Receipt}
        />
        <StatCard
          label="المطلوب من الزبائن"
          value={formatSyp(s.due_syp)}
          hint={s.margin_syp !== null ? `ربح وصلة ${formatSyp(s.margin_syp)}` : "الربح يظهر بعد إدخال تكلفة كل القطع"}
          icon={Coins}
          tone={s.margin_syp !== null && s.margin_syp < 0 ? "alert" : "brand"}
        />
        <StatCard label="المدفوع" value={formatSyp(s.paid_syp)} icon={Wallet} />
        <StatCard label="الباقي" value={formatSyp(s.balance_syp)} icon={Banknote} tone={s.balance_syp > 0 ? "gold" : "brand"} />
      </section>

      {s.unpriced_items > 0 && (
        <p className="mt-4 flex items-center gap-2 rounded-xl bg-gold-100 px-3 py-2 text-sm font-semibold text-gold-600">
          <AlertTriangle className="h-4 w-4" aria-hidden="true" />
          {s.unpriced_items} صورة بلا سعر — افتحي الزبونة ← «المبلغ والاستلام».
        </p>
      )}
      {s.customers_without_deposit > 0 && (
        <p className="mt-4 flex items-center gap-2 rounded-xl bg-gold-100 px-3 py-2 text-sm font-semibold text-gold-600">
          <AlertTriangle className="h-4 w-4" aria-hidden="true" />
          {s.customers_without_deposit} زبونة دفعت أقل من العربون ({s.deposit_percent}%).
        </p>
      )}

      <div className="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <section aria-labelledby="customers-title" className="space-y-3 xl:col-span-2">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h2 id="customers-title" className="text-lg font-bold text-brand-800 dark:text-brand-100">
              الزبائن ({formatNumber(s.customers)})
            </h2>
            {d.customers.length > 0 && (
              <div className="flex flex-wrap gap-2">
                <a
                  href={`/api/baskets/${b.id}/export/sheet`}
                  className="inline-flex items-center gap-1.5 rounded-xl border border-border bg-surface px-3 py-2 text-sm font-bold text-brand-700 hover:bg-brand-50 dark:text-brand-100"
                >
                  <FileText className="h-4 w-4" aria-hidden="true" />
                  ورقة الفرز
                </a>
                <a
                  href={`/api/baskets/${b.id}/export/parcels`}
                  className="inline-flex items-center gap-1.5 rounded-xl border border-border bg-surface px-3 py-2 text-sm font-bold text-brand-700 hover:bg-brand-50 dark:text-brand-100"
                >
                  <Tags className="h-4 w-4" aria-hidden="true" />
                  ليبل + وصل للكل
                </a>
              </div>
            )}
          </div>
          {b.is_open && <AddCustomerForm basketId={b.id} />}
          {d.customers.length === 0 ? (
            <p className="rounded-2xl border border-dashed border-border bg-surface p-6 text-center text-muted">لا زبائن في السلة بعد.</p>
          ) : (
            <ul className="space-y-3">
              {d.customers.map((c) => (
                <CustomerCard key={c.id} basketId={b.id} c={c} open={b.is_open} />
              ))}
            </ul>
          )}
        </section>

        <aside className="space-y-4">
          <CartonsForm basketId={b.id} summary={s} locked={!b.is_open} exchangeRate={b.exchange_rate} />
          {!b.is_open && <StagePanel d={d} />}
          {archive && (
            <div id="archive">
              <ArchivePanel basketId={b.id} p={archive} />
            </div>
          )}
          <p className="rounded-2xl border border-border bg-surface p-4 text-xs leading-6 text-muted">
            كل شيء مع الزبائن بالليرة: سعر القطعة كما اتُّفق معها، والدفعات والباقي. الدرهم لتكلفة الشراء من شي إن فقط (القطع + الشحن
            {" "}× سعر الصرف {formatNumber(b.exchange_rate)})، ومنه يُحسب ربح وصلة.
          </p>
        </aside>
      </div>
    </>
  );
}
