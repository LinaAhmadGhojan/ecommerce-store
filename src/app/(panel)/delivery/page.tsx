import Link from "next/link";
import { AlertTriangle, Banknote, MapPin, Phone, Truck, UserX } from "lucide-react";
import { RequirePermission } from "@/components/auth/RequirePermission";
import { QuickStep } from "@/components/orders/QuickStep";
import { PageHeader } from "@/components/ui/PageHeader";
import { StatCard } from "@/components/ui/StatCard";
import { ApiError } from "@/lib/api";
import { panelFetch } from "@/lib/dal";
import { formatNumber, formatSyp, timeAgo } from "@/lib/format";

export const metadata = { title: "التوصيل" };

type BoardOrder = {
  id: number;
  reference: string;
  status: string;
  status_label: string;
  is_late: boolean;
  customer: { name: string | null; phone: string | null };
  city: string | null;
  driver: { id: number; name: string; phone: string | null } | null;
  tracking_number: string | null;
  total_syp: number;
  collect_syp: number;
  failure_reason: string | null;
  primary: { status: string; label: string } | null;
  updated_at: string | null;
};

type Board = {
  columns: { key: string; label: string; count: number; orders: BoardOrder[] }[];
  totals: { active: number; late: number; to_collect_syp: number };
};

const COLUMN_TONE: Record<string, string> = {
  preparing: "border-t-gold-400",
  shipped: "border-t-brand-400",
  out_for_delivery: "border-t-brand-600",
  failed_delivery: "border-t-red-500",
};

export default function DeliveryPage() {
  return (
    <RequirePermission permission="delivery.manage">
      <PageHeader title="التوصيل" subtitle="طلبات المتجر الجارية حسب المرحلة — الأقدم أولاً" />
      <BoardView />
    </RequirePermission>
  );
}

async function BoardView() {
  let board: Board;
  try {
    board = await panelFetch<Board>("/v1/admin/delivery");
  } catch (e) {
    return <p role="alert" className="rounded-2xl bg-red-50 p-4 font-semibold text-red-700">{e instanceof ApiError ? e.message : "تعذّر تحميل لوحة التوصيل."}</p>;
  }

  return (
    <>
      <section aria-label="ملخص التوصيل" className="mb-6 grid grid-cols-1 gap-3 sm:grid-cols-3">
        <StatCard label="طلبات جارية" value={formatNumber(board.totals.active)} icon={Truck} />
        <StatCard label="متأخرة" value={formatNumber(board.totals.late)} icon={AlertTriangle} tone={board.totals.late > 0 ? "alert" : "brand"} href="/orders?type=store&late=1" />
        <StatCard label="كاش مع المندوبين" value={formatSyp(board.totals.to_collect_syp)} hint="غير مدفوع — يُحصَّل عند التسليم" icon={Banknote} tone="gold" />
      </section>

      {/* على الكمبيوتر: 4 أعمدة · على الجوال: أقسام فوق بعض */}
      <div className="grid grid-cols-1 gap-4 lg:grid-cols-2 2xl:grid-cols-4">
        {board.columns.map((col) => (
          <section key={col.key} aria-labelledby={`col-${col.key}`} className={`rounded-2xl border border-t-4 border-border bg-surface ${COLUMN_TONE[col.key] ?? ""}`}>
            <h2 id={`col-${col.key}`} className="flex items-center justify-between px-4 pt-3 pb-2 font-bold">
              {col.label}
              <span className="rounded-full bg-background px-2 py-0.5 text-sm">{col.count}</span>
            </h2>

            {col.orders.length === 0 ? (
              <p className="px-4 pb-4 text-sm text-muted">لا طلبات.</p>
            ) : (
              <ul className="space-y-2 px-3 pb-3">
                {col.orders.map((o) => (
                  <li key={o.id} className={`rounded-xl border bg-background p-3 ${o.is_late ? "border-red-300" : "border-border"}`}>
                    <Link href={`/orders/store/${o.id}`} className="block">
                      <div className="flex items-start justify-between gap-2">
                        <p className="font-semibold">
                          {o.customer.name ?? "—"} <span className="text-sm font-normal text-muted" dir="ltr">{o.reference}</span>
                        </p>
                        {o.is_late && (
                          <span className="inline-flex shrink-0 items-center gap-1 rounded-full bg-red-100 px-2 py-0.5 text-xs font-bold text-red-700">
                            <AlertTriangle className="h-3 w-3" aria-hidden="true" /> متأخر
                          </span>
                        )}
                      </div>
                      <p className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted">
                        {o.city && (
                          <span className="inline-flex items-center gap-1">
                            <MapPin className="h-3.5 w-3.5" aria-hidden="true" /> {o.city}
                          </span>
                        )}
                        <span className="inline-flex items-center gap-1">
                          {o.driver ? <Truck className="h-3.5 w-3.5" aria-hidden="true" /> : <UserX className="h-3.5 w-3.5" aria-hidden="true" />}
                          {o.driver ? o.driver.name : "بلا مندوب"}
                        </span>
                        <span>{timeAgo(o.updated_at)}</span>
                      </p>
                      {o.failure_reason && <p className="mt-1 text-xs font-semibold text-red-700">{o.failure_reason}</p>}
                      <p className="mt-2 text-sm">
                        {o.collect_syp > 0 ? (
                          <span className="font-bold text-gold-600">تحصيل {formatSyp(o.collect_syp)}</span>
                        ) : (
                          <span className="text-brand-600">مدفوع ✓ · {formatSyp(o.total_syp)}</span>
                        )}
                      </p>
                    </Link>
                    <div className="mt-2 flex items-center gap-2">
                      {o.customer.phone && (
                        <a href={`tel:${o.customer.phone}`} aria-label={`اتصال بـ ${o.customer.name ?? "الزبونة"}`} className="inline-flex min-h-10 min-w-10 items-center justify-center rounded-lg border border-border">
                          <Phone className="h-4 w-4" aria-hidden="true" />
                        </a>
                      )}
                      <div className="flex-1">
                        {o.primary ? (
                          <QuickStep orderId={o.id} status={o.primary.status} label={o.primary.label} />
                        ) : (
                          <Link href={`/orders/store/${o.id}`} className="flex min-h-10 items-center justify-center rounded-lg border border-border text-sm font-semibold">
                            فتح الطلب
                          </Link>
                        )}
                      </div>
                    </div>
                  </li>
                ))}
              </ul>
            )}
          </section>
        ))}
      </div>
    </>
  );
}
