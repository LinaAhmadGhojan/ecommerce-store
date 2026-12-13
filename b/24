import Link from "next/link";
import { AlertTriangle, ChevronLeft, ChevronRight, PackageSearch, Search, ShoppingBasket } from "lucide-react";
import { PageHeader } from "@/components/ui/PageHeader";
import { ApiError } from "@/lib/api";
import { panelFetch, requireUser } from "@/lib/dal";
import { formatSyp, timeAgo } from "@/lib/format";
import { statusTone, type OrderList } from "@/lib/orders";

export const metadata = { title: "الطلبات" };

const TABS = [
  { key: "active", label: "الحالية" },
  { key: "late", label: "المتأخرة" },
  { key: "finished", label: "المنتهية" },
  { key: "all", label: "الكل" },
] as const;

type Params = { type?: string; status?: string; late?: string; q?: string; page?: string };

/** يبني رابط القائمة مع الحفاظ على باقي الفلاتر */
function href(current: Params, change: Partial<Params>) {
  const p = new URLSearchParams();
  const merged = { ...current, ...change };
  for (const [k, v] of Object.entries(merged)) if (v) p.set(k, v);
  const s = p.toString();
  return s ? `/orders?${s}` : "/orders";
}

export default async function OrdersPage({ searchParams }: PageProps<"/orders">) {
  const user = await requireUser();
  if (!user.permissions.includes("orders.manage") && !user.permissions.includes("express.manage")) {
    return <p className="rounded-2xl bg-surface p-6 text-center font-bold">لا تملكين صلاحية هذه الصفحة</p>;
  }

  const sp = (await searchParams) as Record<string, string | undefined>;
  const params: Params = {
    type: sp.type,
    // روابط الرئيسية القديمة: status=new = الروابط الجديدة
    status: sp.status === "new" ? "pending" : sp.status,
    late: sp.late,
    q: sp.q,
    page: sp.page,
  };
  const tab = params.late === "1" ? "late" : (params.status ?? "active");

  const query = new URLSearchParams();
  if (params.type) query.set("type", params.type);
  query.set("status", params.late === "1" ? "active" : (params.status ?? "active"));
  if (params.late === "1") query.set("late", "1");
  if (params.q) query.set("q", params.q);
  if (params.page) query.set("page", params.page);

  let list: OrderList;
  try {
    list = await panelFetch<OrderList>(`/v1/admin/orders?${query}`);
  } catch (e) {
    return <p role="alert" className="rounded-2xl bg-red-50 p-4 font-semibold text-red-700">{e instanceof ApiError ? e.message : "تعذّر تحميل الطلبات."}</p>;
  }

  return (
    <>
      <PageHeader title="الطلبات" subtitle="متجر وصلة، روابط شي إن، والإكسبرس — في قائمة واحدة" />

      <div className="mb-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <nav aria-label="حالة الطلبات" className="flex gap-1 overflow-x-auto rounded-xl bg-surface p-1 ring-1 ring-border">
          {TABS.map((t) => (
            <Link
              key={t.key}
              href={href({ type: params.type, q: params.q }, t.key === "late" ? { late: "1" } : t.key === "active" ? {} : { status: t.key })}
              aria-current={tab === t.key ? "page" : undefined}
              className={`whitespace-nowrap rounded-lg px-3 py-2 text-sm font-semibold ${
                tab === t.key ? "bg-brand-600 text-white" : "text-muted hover:bg-brand-50 dark:hover:bg-white/5"
              }`}
            >
              {t.label}
            </Link>
          ))}
        </nav>

        <form action="/orders" className="relative w-full lg:w-80">
          {params.type && <input type="hidden" name="type" value={params.type} />}
          {params.late && <input type="hidden" name="late" value={params.late} />}
          {params.status && <input type="hidden" name="status" value={params.status} />}
          <label htmlFor="q" className="sr-only">بحث</label>
          <Search className="pointer-events-none absolute start-3 top-1/2 h-5 w-5 -translate-y-1/2 text-muted" aria-hidden="true" />
          <input
            id="q"
            name="q"
            defaultValue={params.q}
            placeholder="اسم، هاتف، أو رقم الطلب"
            className="h-11 w-full rounded-xl border border-border bg-surface ps-10 pe-3 outline-none focus:border-brand-600 focus:ring-2 focus:ring-brand-200"
          />
        </form>
      </div>

      <div className="mb-4 flex flex-wrap gap-2">
        <Chip active={!params.type} href={href({ ...params, page: undefined }, { type: undefined })}>
          الكل
        </Chip>
        {list.types.map((t) => (
          <Chip key={t.key} active={params.type === t.key} href={href({ ...params, page: undefined }, { type: t.key })}>
            {t.label}
          </Chip>
        ))}
        <span className="ms-auto self-center text-sm text-muted">{list.meta.total} طلب</span>
      </div>

      {list.data.length === 0 ? (
        <div className="flex flex-col items-center rounded-2xl border border-dashed border-border bg-surface px-6 py-14 text-center">
          <PackageSearch className="h-10 w-10 text-brand-400" aria-hidden="true" />
          <p className="mt-3 font-bold">لا طلبات هنا</p>
          <p className="mt-1 text-sm text-muted">{tab === "late" ? "لا شيء متأخر 🎉" : "جرّبي تبويباً أو فلتراً آخر."}</p>
        </div>
      ) : (
        <ul className="divide-y divide-border overflow-hidden rounded-2xl border border-border bg-surface">
          {list.data.map((o) => (
            <li key={`${o.type}-${o.id}`}>
              <Link href={`/orders/${o.type}/${o.id}`} className="flex items-center gap-3 px-4 py-3 hover:bg-brand-50 dark:hover:bg-white/5">
                <span className="w-16 shrink-0 rounded-lg bg-brand-100 px-2 py-1 text-center text-xs font-bold text-brand-800">{o.type_label}</span>
                <div className="min-w-0 flex-1">
                  <p className="truncate font-semibold">
                    {o.customer.name ?? "—"} <span className="text-sm font-normal text-muted" dir="ltr">{o.reference}</span>
                  </p>
                  <p className="flex flex-wrap items-center gap-x-2 text-xs text-muted">
                    <span dir="ltr">{o.customer.phone}</span>
                    <span>· {timeAgo(o.created_at)}</span>
                    {o.basket_id && (
                      <span className="inline-flex items-center gap-1">
                        · <ShoppingBasket className="h-3.5 w-3.5" aria-hidden="true" /> سلة
                      </span>
                    )}
                  </p>
                </div>
                <div className="flex shrink-0 flex-col items-end gap-1">
                  <span className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-bold ${statusTone(o)}`}>
                    {o.is_late && !o.finished && <AlertTriangle className="h-3 w-3" aria-hidden="true" />}
                    {o.status_label}
                  </span>
                  {o.amount_syp !== null && <span className="text-sm font-bold">{formatSyp(o.amount_syp)}</span>}
                </div>
              </Link>
            </li>
          ))}
        </ul>
      )}

      {list.meta.last_page > 1 && (
        <nav aria-label="الصفحات" className="mt-4 flex items-center justify-center gap-3">
          {list.meta.page > 1 && (
            <Link href={href(params, { page: String(list.meta.page - 1) })} className="inline-flex min-h-11 items-center gap-1 rounded-xl border border-border px-3 font-semibold">
              <ChevronRight className="h-4 w-4" aria-hidden="true" /> السابقة
            </Link>
          )}
          <span className="text-sm text-muted">
            صفحة {list.meta.page} من {list.meta.last_page}
          </span>
          {list.meta.page < list.meta.last_page && (
            <Link href={href(params, { page: String(list.meta.page + 1) })} className="inline-flex min-h-11 items-center gap-1 rounded-xl border border-border px-3 font-semibold">
              التالية <ChevronLeft className="h-4 w-4" aria-hidden="true" />
            </Link>
          )}
        </nav>
      )}
    </>
  );
}

function Chip({ active, href, children }: { active: boolean; href: string; children: React.ReactNode }) {
  return (
    <Link
      href={href}
      aria-current={active ? "true" : undefined}
      className={`rounded-full px-3 py-1.5 text-sm font-semibold ring-1 ${
        active ? "bg-brand-800 text-white ring-brand-800" : "bg-surface ring-border hover:bg-brand-50 dark:hover:bg-white/5"
      }`}
    >
      {children}
    </Link>
  );
}
