import Link from "next/link";
import { AlertTriangle, Boxes, Eye, PackageX, Tags } from "lucide-react";
import { RequirePermission } from "@/components/auth/RequirePermission";
import { NewProduct } from "@/components/catalog/CatalogForms";
import { StatCard } from "@/components/ui/StatCard";
import { ApiError, mediaUrl } from "@/lib/api";
import type { CatalogOptions, ProductList } from "@/lib/catalog";
import { panelFetch } from "@/lib/dal";
import { formatAed, formatSyp } from "@/lib/format";

export const metadata = { title: "المتجر" };

const STOCK = [["", "كل المخزون"], ["low", "قرب يخلص"], ["out", "خلص"]] as const;
const STATUS = [["", "الكل"], ["active", "ظاهر"], ["hidden", "مخفي"]] as const;

export default async function StorePage({ searchParams }: PageProps<"/store">) {
  const sp = await searchParams;
  const get = (k: string) => (typeof sp[k] === "string" ? (sp[k] as string) : "");
  return (
    <RequirePermission permission="catalog.manage">
      <View q={get("q")} stock={get("stock")} status={get("status")} vendor={get("vendor_id")} category={get("category_id")} page={get("page") || "1"} />
    </RequirePermission>
  );
}

async function View(f: { q: string; stock: string; status: string; vendor: string; category: string; page: string }) {
  const qs = new URLSearchParams(Object.entries({ q: f.q, stock: f.stock, status: f.status, vendor_id: f.vendor, category_id: f.category, page: f.page }).filter(([, v]) => v));
  let list: ProductList;
  let opts: CatalogOptions;
  try {
    [list, opts] = await Promise.all([panelFetch<ProductList>(`/v1/admin/catalog/products?${qs}`), panelFetch<CatalogOptions>("/v1/admin/catalog/options")]);
  } catch (e) {
    return <p role="alert" className="rounded-2xl bg-red-50 p-4 font-semibold text-red-700">{e instanceof ApiError ? e.message : "تعذّر التحميل."}</p>;
  }
  const link = (patch: Record<string, string>) => {
    const p = new URLSearchParams(qs);
    p.delete("page");
    Object.entries(patch).forEach(([k, v]) => (v ? p.set(k, v) : p.delete(k)));
    const str = p.toString();
    return str ? `/store?${str}` : "/store";
  };
  const st = list.stats;

  return (
    <>
      <header className="mb-5 flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-2xl font-extrabold text-brand-800 dark:text-brand-100">المتجر</h1>
          <p className="text-sm text-muted">المنتجات وألوانها ومقاساتها ومخزونها. السعر بالدرهم، وسعر الزبونة بالليرة بيتحسب لحاله.</p>
        </div>
        <Link href="/store/taxonomy" className="inline-flex min-h-11 items-center gap-2 rounded-xl border border-border px-4 font-semibold hover:bg-brand-50 dark:hover:bg-white/5">
          <Tags className="h-5 w-5" aria-hidden="true" /> التصنيفات والماركات والمتاجر
        </Link>
      </header>

      <section aria-label="ملخص المتجر" className="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatCard label="المنتجات" value={String(st.products)} icon={Boxes} />
        <StatCard label="ظاهرة بالمتجر" value={String(st.active)} icon={Eye} />
        <StatCard label="قرب يخلص مخزونها" value={String(st.low_stock)} icon={AlertTriangle} tone={st.low_stock ? "gold" : "brand"} />
        <StatCard label="فيها مقاس خلص" value={String(st.out_of_stock)} icon={PackageX} tone={st.out_of_stock ? "alert" : "brand"} />
      </section>

      <div className="mb-4">
        <NewProduct options={opts} />
      </div>

      <form action="/store" className="mb-3 flex flex-wrap gap-2">
        <input name="q" defaultValue={f.q} placeholder="ابحثي باسم المنتج أو SKU…" className="min-h-11 flex-1 rounded-xl border border-border bg-surface px-3" />
        <select name="vendor_id" defaultValue={f.vendor} className="min-h-11 rounded-xl border border-border bg-surface px-3" aria-label="المتجر">
          <option value="">كل المتاجر</option>
          {opts.vendors.map((v) => <option key={v.id} value={v.id}>{v.name}</option>)}
        </select>
        <select name="category_id" defaultValue={f.category} className="min-h-11 max-w-56 rounded-xl border border-border bg-surface px-3" aria-label="التصنيف">
          <option value="">كل التصنيفات</option>
          {opts.categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
        </select>
        {f.stock && <input type="hidden" name="stock" value={f.stock} />}
        {f.status && <input type="hidden" name="status" value={f.status} />}
        <button className="min-h-11 rounded-xl bg-brand-600 px-4 font-bold text-white">بحث</button>
      </form>

      <nav aria-label="فلترة" className="mb-4 flex flex-wrap gap-2">
        {STOCK.map(([v, l]) => (
          <Link key={`s${v}`} href={link({ stock: v })} aria-current={f.stock === v ? "page" : undefined} className={`rounded-full px-3 py-1.5 text-sm font-bold ${f.stock === v ? "bg-brand-600 text-white" : "border border-border bg-surface text-muted"}`}>{l}</Link>
        ))}
        <span className="mx-1 w-px bg-border" aria-hidden="true" />
        {STATUS.map(([v, l]) => (
          <Link key={`a${v}`} href={link({ status: v })} aria-current={f.status === v ? "page" : undefined} className={`rounded-full px-3 py-1.5 text-sm font-bold ${f.status === v ? "bg-brand-600 text-white" : "border border-border bg-surface text-muted"}`}>{l}</Link>
        ))}
      </nav>

      {list.data.length === 0 ? (
        <p className="rounded-2xl border border-dashed border-border bg-surface p-6 text-center text-muted">ما في منتجات بهالفلترة.</p>
      ) : (
        <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
          {list.data.map((p) => (
            <li key={p.id}>
              <Link href={`/store/products/${p.id}`} className={`block overflow-hidden rounded-2xl border border-border bg-surface transition hover:border-brand-400 ${p.is_active ? "" : "opacity-60"}`}>
                <div className="relative aspect-[3/4] bg-white">
                  {p.image_url ? (
                    // eslint-disable-next-line @next/next/no-img-element
                    <img src={mediaUrl(p.image_url) ?? ""} alt="" className="h-full w-full object-cover" loading="lazy" />
                  ) : (
                    <div className="grid h-full place-items-center text-muted">بلا صورة</div>
                  )}
                  {!p.is_active && <span className="absolute start-2 top-2 rounded-md bg-brand-900/85 px-2 py-0.5 text-xs font-bold text-white">مخفي</span>}
                  {p.out_of_stock > 0 && <span className="absolute end-2 top-2 rounded-md bg-red-600 px-2 py-0.5 text-xs font-bold text-white">{p.out_of_stock} خلص</span>}
                </div>
                <div className="space-y-0.5 p-2.5">
                  <p className="line-clamp-2 text-sm font-bold">{p.name}</p>
                  <p className="text-xs text-muted">{p.vendor}{p.category ? ` · ${p.category}` : ""}</p>
                  <p className="text-sm"><b>{p.price_syp !== null ? formatSyp(p.price_syp) : "—"}</b> <span className="text-xs text-muted">({p.price !== null ? formatAed(p.price) : "—"})</span></p>
                  <p className="text-xs text-muted">{p.variants} نسخة · مخزون {p.stock_total}{p.sales_count ? ` · انباع ${p.sales_count}` : ""}</p>
                </div>
              </Link>
            </li>
          ))}
        </ul>
      )}

      {list.meta.last_page > 1 && (
        <nav aria-label="الصفحات" className="mt-4 flex items-center justify-between text-sm font-semibold">
          {list.meta.current_page > 1 ? <Link href={`${link({})}${link({}).includes("?") ? "&" : "?"}page=${list.meta.current_page - 1}`} className="text-brand-600">→ السابق</Link> : <span />}
          <span className="text-muted">صفحة {list.meta.current_page} من {list.meta.last_page} · {list.meta.total} منتج</span>
          {list.meta.current_page < list.meta.last_page ? <Link href={`${link({})}${link({}).includes("?") ? "&" : "?"}page=${list.meta.current_page + 1}`} className="text-brand-600">التالي ←</Link> : <span />}
        </nav>
      )}
    </>
  );
}
