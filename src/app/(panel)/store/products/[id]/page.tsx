import Link from "next/link";
import { notFound } from "next/navigation";
import { ArrowRight } from "lucide-react";
import { RequirePermission } from "@/components/auth/RequirePermission";
import { ColorCard, NewColor, ProductActions, ProductForm } from "@/components/catalog/CatalogForms";
import { ApiError, mediaUrl } from "@/lib/api";
import type { CatalogOptions, ProductDetail } from "@/lib/catalog";
import { panelFetch } from "@/lib/dal";

export const metadata = { title: "منتج" };

export default async function ProductPage({ params, searchParams }: PageProps<"/store/products/[id]">) {
  const { id } = await params;
  const sp = await searchParams;
  if (!/^\d+$/.test(id)) notFound();
  return (
    <RequirePermission permission="catalog.manage">
      <View id={id} isNew={sp.new === "1"} />
    </RequirePermission>
  );
}

async function View({ id, isNew }: { id: string; isNew: boolean }) {
  let d: ProductDetail;
  let opts: CatalogOptions;
  try {
    [d, opts] = await Promise.all([panelFetch<ProductDetail>(`/v1/admin/catalog/products/${id}`), panelFetch<CatalogOptions>("/v1/admin/catalog/options")]);
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) notFound();
    return <p role="alert" className="rounded-2xl bg-red-50 p-4 font-semibold text-red-700">{e instanceof ApiError ? e.message : "تعذّر التحميل."}</p>;
  }
  d.colors.forEach((c) => c.images.forEach((img) => (img.url = mediaUrl(img.url) ?? img.url)));
  const p = d.product;

  return (
    <>
      <Link href="/store" className="mb-3 inline-flex items-center gap-1 text-sm font-semibold text-brand-600">
        <ArrowRight className="h-4 w-4" aria-hidden="true" /> كل المنتجات
      </Link>
      <header className="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-2xl font-extrabold text-brand-800 dark:text-brand-100">{p.name}</h1>
          <p className="text-sm text-muted">
            {p.vendor}{p.category ? ` · ${p.category}` : ""} · {p.variants} نسخة · مخزون {p.stock_total}
            {!p.is_active && <span className="ms-2 rounded-full bg-gold-100 px-2 py-0.5 text-xs font-bold text-gold-600">مخفي عن الزبائن</span>}
          </p>
        </div>
        <ProductActions id={p.id} active={p.is_active} />
      </header>

      {isNew && (
        <p className="mb-4 rounded-2xl bg-brand-50 p-3 text-sm font-semibold text-brand-800 dark:bg-white/5 dark:text-brand-100">
          انضاف المنتج وهو مخفي. ضيفي لون واحد على الأقل بصوره ومقاساته، وبعدين علّمي «ظاهر بالمتجر».
        </p>
      )}

      <div className="grid grid-cols-1 gap-6 xl:grid-cols-5">
        <section aria-labelledby="colors-title" className="space-y-3 xl:col-span-3">
          <div className="flex items-center justify-between">
            <h2 id="colors-title" className="text-lg font-bold text-brand-800 dark:text-brand-100">الألوان والمقاسات ({d.colors.length})</h2>
          </div>
          {d.colors.length === 0 && <p className="rounded-2xl border border-dashed border-border bg-surface p-6 text-center text-muted">لسا ما في ألوان — المنتج ما بيبيّن للزبائن بلا لون ومقاس.</p>}
          {d.colors.map((c) => (
            <ColorCard key={c.key} productId={p.id} color={c} defaultPrice={p.price} />
          ))}
          <NewColor productId={p.id} defaultPrice={p.price} />
        </section>

        <aside className="xl:col-span-2">
          <ProductForm d={d} options={opts} />
        </aside>
      </div>
    </>
  );
}
