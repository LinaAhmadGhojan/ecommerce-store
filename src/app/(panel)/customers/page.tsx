import Link from "next/link";
import { Search, Users } from "lucide-react";
import { RequirePermission } from "@/components/auth/RequirePermission";
import { PageHeader } from "@/components/ui/PageHeader";
import { ApiError } from "@/lib/api";
import { panelFetch } from "@/lib/dal";
import { formatNumber, formatSyp, timeAgo } from "@/lib/format";

export const metadata = { title: "الزبائن" };

type CustomerRow = {
  id: number;
  name: string;
  phone: string | null;
  email: string | null;
  orders_count: number;
  due_syp: number;
  paid_syp: number;
  balance_syp: number;
  last_order_at: string | null;
};

export default async function CustomersPage({ searchParams }: PageProps<"/customers">) {
  const sp = (await searchParams) as Record<string, string | undefined>;
  const q = sp.q?.trim() ?? "";
  const page = sp.page && /^\d+$/.test(sp.page) ? sp.page : "1";

  return (
    <RequirePermission permission="customers.manage">
      <PageHeader title="الزبائن" subtitle="من عليها مبلغ أولاً — اضغطي على الزبونة لكشف حسابها" />

      <form action="/customers" className="relative mb-4 max-w-md">
        <label htmlFor="q" className="sr-only">بحث</label>
        <Search className="pointer-events-none absolute start-3 top-1/2 h-5 w-5 -translate-y-1/2 text-muted" aria-hidden="true" />
        <input id="q" name="q" defaultValue={q} placeholder="الاسم أو رقم الهاتف" className="h-11 w-full rounded-xl border border-border bg-surface ps-10 pe-3 outline-none focus:border-brand-600 focus:ring-2 focus:ring-brand-200" />
      </form>

      <List q={q} page={page} />
    </RequirePermission>
  );
}

async function List({ q, page }: { q: string; page: string }) {
  let res: { data: CustomerRow[]; meta: { page: number; last_page: number; total: number } };
  try {
    res = await panelFetch(`/v1/admin/customers?${new URLSearchParams({ ...(q ? { q } : {}), page })}`);
  } catch (e) {
    return <p role="alert" className="rounded-2xl bg-red-50 p-4 font-semibold text-red-700">{e instanceof ApiError ? e.message : "تعذّر تحميل الزبائن."}</p>;
  }

  if (res.data.length === 0) {
    return (
      <div className="flex flex-col items-center rounded-2xl border border-dashed border-border bg-surface px-6 py-14 text-center">
        <Users className="h-10 w-10 text-brand-400" aria-hidden="true" />
        <p className="mt-3 font-bold">{q ? "لا نتائج لهذا البحث" : "لا زبائن بعد"}</p>
      </div>
    );
  }

  const link = (p: number) => `/customers?${new URLSearchParams({ ...(q ? { q } : {}), page: String(p) })}`;

  return (
    <>
      <p className="mb-2 text-sm text-muted">{formatNumber(res.meta.total)} زبونة</p>
      <ul className="divide-y divide-border overflow-hidden rounded-2xl border border-border bg-surface">
        {res.data.map((c) => (
          <li key={c.id}>
            <Link href={`/customers/${c.id}`} className="flex items-center gap-3 px-4 py-3 hover:bg-brand-50 dark:hover:bg-white/5">
              <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-brand-100 font-bold text-brand-800">
                {c.name.trim().charAt(0)}
              </span>
              <div className="min-w-0 flex-1">
                <p className="truncate font-semibold">{c.name}</p>
                <p className="text-xs text-muted">
                  <span dir="ltr">{c.phone ?? "—"}</span> · {formatNumber(c.orders_count)} طلب
                  {c.last_order_at && ` · آخر طلب ${timeAgo(c.last_order_at)}`}
                </p>
              </div>
              <div className="shrink-0 text-end">
                {c.balance_syp > 0 ? (
                  <p className="font-bold text-gold-600">باقٍ {formatSyp(c.balance_syp)}</p>
                ) : (
                  <p className="text-sm font-semibold text-brand-600">{c.due_syp > 0 ? "مسدّدة ✓" : "—"}</p>
                )}
                {c.due_syp > 0 && <p className="text-xs text-muted">من {formatSyp(c.due_syp)}</p>}
              </div>
            </Link>
          </li>
        ))}
      </ul>

      {res.meta.last_page > 1 && (
        <nav aria-label="الصفحات" className="mt-4 flex items-center justify-center gap-3 text-sm">
          {res.meta.page > 1 && <Link href={link(res.meta.page - 1)} className="rounded-xl border border-border px-3 py-2 font-semibold">السابقة</Link>}
          <span className="text-muted">صفحة {res.meta.page} من {res.meta.last_page}</span>
          {res.meta.page < res.meta.last_page && <Link href={link(res.meta.page + 1)} className="rounded-xl border border-border px-3 py-2 font-semibold">التالية</Link>}
        </nav>
      )}
    </>
  );
}
