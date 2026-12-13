import Link from "next/link";
import { ArrowRight, History, ShieldAlert } from "lucide-react";
import { RequirePermission } from "@/components/auth/RequirePermission";
import { PageHeader } from "@/components/ui/PageHeader";
import { ApiError } from "@/lib/api";
import { panelFetch } from "@/lib/dal";
import { formatDay, timeAgo } from "@/lib/format";

export const metadata = { title: "سجل النشاط" };

type Row = { id: number; user: string; label: string; ok: boolean; status: number; href: string | null; summary: string | null; ip: string | null; at: string | null };

export default async function AuditPage({ searchParams }: PageProps<"/settings/audit">) {
  const sp = (await searchParams) as Record<string, string | undefined>;
  const failed = sp.failed === "1";
  const date = sp.date && /^\d{4}-\d{2}-\d{2}$/.test(sp.date) ? sp.date : undefined;
  const page = sp.page && /^\d+$/.test(sp.page) ? sp.page : "1";

  const q = new URLSearchParams({ page });
  if (failed) q.set("failed", "1");
  if (date) q.set("date", date);
  const link = (p: Record<string, string | undefined>) => {
    const u = new URLSearchParams();
    const merged = { failed: failed ? "1" : undefined, date, ...p };
    Object.entries(merged).forEach(([k, v]) => v && u.set(k, v));
    return `/settings/audit${u.size ? `?${u}` : ""}`;
  };

  return (
    <RequirePermission permission="staff.manage">
      <Link href="/settings" className="mb-3 inline-flex items-center gap-1 text-sm font-semibold text-brand-600">
        <ArrowRight className="h-4 w-4" aria-hidden="true" /> الإعدادات
      </Link>
      <PageHeader title="سجل النشاط" subtitle="من فعل ماذا ومتى — يُسجَّل تلقائياً ولا يُحذف" />

      <div className="mb-4 flex flex-wrap items-center gap-2">
        <Link href={link({ failed: undefined, page: undefined })} aria-current={!failed ? "page" : undefined} className={`rounded-full px-3 py-1.5 text-sm font-semibold ring-1 ${!failed ? "bg-brand-800 text-white ring-brand-800" : "bg-surface ring-border"}`}>الكل</Link>
        <Link href={link({ failed: "1", page: undefined })} aria-current={failed ? "page" : undefined} className={`inline-flex items-center gap-1 rounded-full px-3 py-1.5 text-sm font-semibold ring-1 ${failed ? "bg-red-600 text-white ring-red-600" : "bg-surface ring-border"}`}>
          <ShieldAlert className="h-4 w-4" aria-hidden="true" /> المرفوض فقط (دخول فاشل…)
        </Link>
        <form action="/settings/audit" className="ms-auto flex items-center gap-2">
          {failed && <input type="hidden" name="failed" value="1" />}
          <label htmlFor="date" className="text-sm text-muted">يوم:</label>
          <input id="date" name="date" type="date" defaultValue={date} className="h-10 rounded-xl border border-border bg-surface px-2" />
          <button type="submit" className="h-10 rounded-xl border border-border px-3 text-sm font-semibold">عرض</button>
        </form>
      </div>

      <List query={q.toString()} link={link} />
    </RequirePermission>
  );
}

async function List({ query, link }: { query: string; link: (p: Record<string, string | undefined>) => string }) {
  let res: { data: Row[]; meta: { page: number; last_page: number; total: number } };
  try {
    res = await panelFetch(`/v1/admin/audit?${query}`);
  } catch (e) {
    return <p role="alert" className="rounded-2xl bg-red-50 p-4 font-semibold text-red-700">{e instanceof ApiError ? e.message : "تعذّر التحميل."}</p>;
  }

  if (res.data.length === 0) {
    return (
      <div className="flex flex-col items-center rounded-2xl border border-dashed border-border bg-surface px-6 py-14 text-center">
        <History className="h-10 w-10 text-brand-400" aria-hidden="true" />
        <p className="mt-3 font-bold">لا نشاط هنا</p>
      </div>
    );
  }

  return (
    <>
      <ul className="divide-y divide-border overflow-hidden rounded-2xl border border-border bg-surface">
        {res.data.map((r) => (
          <li key={r.id} className="flex items-start gap-3 px-4 py-3">
            <span className={`mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full ${r.ok ? "bg-brand-400" : "bg-red-500"}`} aria-hidden="true" />
            <div className="min-w-0 flex-1">
              <p className="text-sm">
                <b>{r.user}</b> · {r.href ? <Link href={r.href} className="font-semibold text-brand-600 hover:underline">{r.label}</Link> : <span className="font-semibold">{r.label}</span>}
                {!r.ok && <span className="ms-2 rounded bg-red-100 px-1.5 text-xs font-bold text-red-700">رُفض ({r.status})</span>}
              </p>
              {r.summary && <p className="truncate text-xs text-muted">{r.summary}</p>}
            </div>
            <div className="shrink-0 text-end text-xs text-muted">
              <p>{timeAgo(r.at)}</p>
              <p>{formatDay(r.at)}</p>
              {r.ip && <p dir="ltr">{r.ip}</p>}
            </div>
          </li>
        ))}
      </ul>
      {res.meta.last_page > 1 && (
        <nav aria-label="الصفحات" className="mt-4 flex items-center justify-center gap-3 text-sm">
          {res.meta.page > 1 && <Link href={link({ page: String(res.meta.page - 1) })} className="rounded-xl border border-border px-3 py-2 font-semibold">الأحدث</Link>}
          <span className="text-muted">صفحة {res.meta.page} من {res.meta.last_page}</span>
          {res.meta.page < res.meta.last_page && <Link href={link({ page: String(res.meta.page + 1) })} className="rounded-xl border border-border px-3 py-2 font-semibold">الأقدم</Link>}
        </nav>
      )}
    </>
  );
}
