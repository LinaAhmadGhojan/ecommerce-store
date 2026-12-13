import Link from "next/link";
import { notFound } from "next/navigation";
import { AlertTriangle, ArrowRight, Check, HelpCircle, Package } from "lucide-react";
import { RequirePermission } from "@/components/auth/RequirePermission";
import { RestartHint, SortBoard, type SortCustomer } from "@/components/sorting/SortBoard";
import { StatCard } from "@/components/ui/StatCard";
import { ApiError, mediaUrl } from "@/lib/api";
import { panelFetch } from "@/lib/dal";

export const metadata = { title: "الفرز" };

type SortData = {
  basket: { id: number; title: string; stage: string | null; is_open: boolean };
  progress: { pieces: number; found: number; missing: number; damaged: number; left: number; customers: number; ready_to_pack: number; packed: number };
  customers: SortCustomer[];
};

export default async function SortPage({ params }: PageProps<"/baskets/[id]/sort">) {
  const { id } = await params;
  if (!/^\d+$/.test(id)) notFound();
  return (
    <RequirePermission permission="baskets.manage">
      <View id={Number(id)} />
    </RequirePermission>
  );
}

async function View({ id }: { id: number }) {
  let d: SortData;
  try {
    d = await panelFetch<SortData>(`/v1/admin/baskets/${id}/sorting`);
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) notFound();
    return <p role="alert" className="rounded-2xl bg-red-50 p-4 font-semibold text-red-700">{e instanceof ApiError ? e.message : "تعذّر التحميل."}</p>;
  }
  d.customers.forEach((c) => c.items.forEach((it) => (it.image_url = mediaUrl(it.image_url))));
  const p = d.progress;
  const done = p.pieces ? Math.round(((p.pieces - p.left) / p.pieces) * 100) : 0;

  return (
    <>
      <Link href={`/baskets/${id}`} className="mb-3 inline-flex items-center gap-1 text-sm font-semibold text-brand-600">
        <ArrowRight className="h-4 w-4" aria-hidden="true" /> رجوع للسلة
      </Link>
      <header className="mb-4">
        <h1 className="text-2xl font-extrabold text-brand-800 dark:text-brand-100">فرز {d.basket.title}</h1>
        <p className="text-sm text-muted">علّمي كل قطعة: وصلت أو ناقصة أو تالفة. الناقص والتالف بينخصم من مبلغ الزبونة. لما تكمل قطع الزبونة غلّفي طردها واطبعي الليبل.</p>
      </header>

      {d.basket.is_open ? (
        <p className="rounded-2xl bg-gold-100 p-4 font-semibold text-gold-600">السلة لسا مفتوحة — الفرز بيبلّش بعد التسكير ووصول الشحنة.</p>
      ) : (
        <>
          <div className="mb-4">
            <div className="mb-1 flex justify-between text-sm font-semibold">
              <span>انفرز {p.pieces - p.left} من {p.pieces} قطعة</span>
              <span>{done}%</span>
            </div>
            <div className="h-3 overflow-hidden rounded-full bg-background" role="progressbar" aria-valuenow={done} aria-valuemin={0} aria-valuemax={100} aria-label="تقدّم الفرز">
              <div className="h-full rounded-full bg-brand-600 transition-all" style={{ width: `${done}%` }} />
            </div>
          </div>

          <section aria-label="ملخص الفرز" className="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
            <StatCard label="وصلت" value={String(p.found)} icon={Check} />
            <StatCard label="ناقصة" value={String(p.missing)} icon={HelpCircle} tone={p.missing ? "gold" : "brand"} />
            <StatCard label="تالفة" value={String(p.damaged)} icon={AlertTriangle} tone={p.damaged ? "alert" : "brand"} />
            <StatCard label="طرود متغلّفة" value={`${p.packed} / ${p.customers}`} icon={Package} />
          </section>

          <RestartHint />
          <div className="mt-3">
            <SortBoard basketId={id} customers={d.customers} />
          </div>
        </>
      )}
    </>
  );
}
