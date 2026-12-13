import Link from "next/link";
import { ArrowRight } from "lucide-react";
import { RequirePermission } from "@/components/auth/RequirePermission";
import { BrandRow, CategoryRow, VendorRow } from "@/components/catalog/CatalogForms";
import { ApiError } from "@/lib/api";
import type { CatalogOptions, Taxonomy } from "@/lib/catalog";
import { panelFetch } from "@/lib/dal";

export const metadata = { title: "التصنيفات والماركات" };

export default function TaxonomyPage() {
  return (
    <RequirePermission permission="catalog.manage">
      <View />
    </RequirePermission>
  );
}

async function View() {
  let t: Taxonomy;
  let opts: CatalogOptions;
  try {
    [t, opts] = await Promise.all([panelFetch<Taxonomy>("/v1/admin/catalog/taxonomy"), panelFetch<CatalogOptions>("/v1/admin/catalog/options")]);
  } catch (e) {
    return <p role="alert" className="rounded-2xl bg-red-50 p-4 font-semibold text-red-700">{e instanceof ApiError ? e.message : "تعذّر التحميل."}</p>;
  }
  const pathName = new Map(opts.categories.map((c) => [c.id, c.name]));
  const cats = [...t.categories].sort((a, b) => (pathName.get(a.id) ?? a.name).localeCompare(pathName.get(b.id) ?? b.name, "ar"));

  return (
    <>
      <Link href="/store" className="mb-3 inline-flex items-center gap-1 text-sm font-semibold text-brand-600">
        <ArrowRight className="h-4 w-4" aria-hidden="true" /> المتجر
      </Link>
      <h1 className="mb-5 text-2xl font-extrabold text-brand-800 dark:text-brand-100">التصنيفات والماركات والمتاجر</h1>

      <div className="grid grid-cols-1 gap-6 xl:grid-cols-2">
        <section aria-labelledby="cats" className="rounded-2xl border border-border bg-surface p-4">
          <h2 id="cats" className="mb-2 font-bold text-brand-800 dark:text-brand-100">التصنيفات ({t.categories.length})</h2>
          <div className="rounded-xl bg-background px-3"><CategoryRow categories={opts.categories} /></div>
          <div className="mt-2 max-h-[60vh] divide-y divide-border overflow-y-auto">
            {cats.map((c) => (
              <div key={c.id}>
                <p className="pt-2 text-xs text-muted">{pathName.get(c.id)}</p>
                <CategoryRow c={c} categories={opts.categories} />
              </div>
            ))}
          </div>
        </section>

        <div className="space-y-6">
          <section aria-labelledby="brands" className="rounded-2xl border border-border bg-surface p-4">
            <h2 id="brands" className="mb-2 font-bold text-brand-800 dark:text-brand-100">الماركات ({t.brands.length})</h2>
            <div className="rounded-xl bg-background px-3"><BrandRow /></div>
            <div className="divide-y divide-border">
              {t.brands.map((b) => <BrandRow key={b.id} b={b} />)}
            </div>
          </section>

          <section aria-labelledby="vendors" className="rounded-2xl border border-border bg-surface p-4">
            <h2 id="vendors" className="mb-1 font-bold text-brand-800 dark:text-brand-100">المتاجر ({t.vendors.length})</h2>
            <p className="mb-2 text-xs text-muted">المتجر المسكّر ما بتنطلب منتجاته. إضافة تاجر جديد بتجي مع لوحة التجار (الإصدار 3).</p>
            <div className="divide-y divide-border">
              {t.vendors.map((v) => <VendorRow key={v.id} v={v} />)}
            </div>
          </section>
        </div>
      </div>
    </>
  );
}
