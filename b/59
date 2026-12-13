"use client";

import { useActionState, useState, useTransition } from "react";
import { ImagePlus, Plus, Save, Trash2, X } from "lucide-react";
import { createProduct, deleteColor, deleteProduct, saveBrand, saveCategory, saveColor, saveVendor, setProductActive, updateProduct } from "@/app/actions/catalog";
import { btn, FormMessage, inputCls, Label } from "@/components/ui/form";
import type { ActionResult } from "@/lib/baskets";
import { type CatalogOptions, customerSyp, type ProductColor, type ProductDetail, type Taxonomy } from "@/lib/catalog";
import { compressImage } from "@/lib/compress-image";
import { formatSyp } from "@/lib/format";

// ── منتج جديد ─────────────────────────────────────────

export function NewProduct({ options }: { options: CatalogOptions }) {
  const [open, setOpen] = useState(false);
  const [state, action, pending] = useActionState(createProduct, undefined);

  if (!open) {
    return (
      <button type="button" onClick={() => setOpen(true)} className={btn.gold}>
        <Plus className="h-5 w-5" aria-hidden="true" /> منتج جديد
      </button>
    );
  }
  return (
    <form action={action} className="grid grid-cols-1 gap-3 rounded-2xl border-2 border-brand-400 bg-surface p-4 sm:grid-cols-2 lg:grid-cols-4">
      <div className="sm:col-span-2 lg:col-span-4"><FormMessage state={state} /></div>
      <div className="sm:col-span-2">
        <Label htmlFor="np-name">اسم المنتج</Label>
        <input id="np-name" name="name" required autoFocus className={inputCls} />
      </div>
      <div>
        <Label htmlFor="np-vendor">المتجر</Label>
        <select id="np-vendor" name="vendor_id" required defaultValue={options.vendors[0]?.id} className={inputCls}>
          {options.vendors.map((v) => <option key={v.id} value={v.id}>{v.name}</option>)}
        </select>
      </div>
      <div>
        <Label htmlFor="np-price">السعر (درهم)</Label>
        <input id="np-price" name="price" inputMode="decimal" required className={inputCls} />
      </div>
      <div className="sm:col-span-2">
        <Label htmlFor="np-cat">التصنيف</Label>
        <select id="np-cat" name="category_id" defaultValue="" className={inputCls}>
          <option value="">— بلا تصنيف —</option>
          {options.categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
        </select>
      </div>
      <div className="flex items-end gap-2 sm:col-span-2">
        <button type="submit" disabled={pending} className={btn.primary}>{pending ? "جارٍ الإضافة…" : "إضافة وكمّلي الألوان والصور"}</button>
        <button type="button" onClick={() => setOpen(false)} className={btn.ghost}>إلغاء</button>
      </div>
    </form>
  );
}

// ── بيانات المنتج ─────────────────────────────────────

export function ProductForm({ d, options }: { d: ProductDetail; options: CatalogOptions }) {
  const p = d.product;
  const [state, action, pending] = useActionState(updateProduct.bind(null, p.id), undefined);
  const [price, setPrice] = useState(String(p.price ?? ""));
  const [kind, setKind] = useState<"product" | "accessory">(p.pricing_type ?? p.pricing_kind);
  const aed = Number(price.replace(/[,،\s]/g, ""));

  return (
    <form action={action} className="space-y-3 rounded-2xl border border-border bg-surface p-4">
      <h2 className="font-bold text-brand-800 dark:text-brand-100">بيانات المنتج</h2>
      <FormMessage state={state} />
      <div>
        <Label htmlFor="p-name">الاسم</Label>
        <input id="p-name" name="name" required defaultValue={p.name} className={inputCls} />
      </div>
      <div>
        <Label htmlFor="p-desc">الوصف</Label>
        <textarea id="p-desc" name="description" rows={3} maxLength={2000} defaultValue={p.description ?? ""} className={inputCls} />
      </div>
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <div>
          <Label htmlFor="p-vendor">المتجر</Label>
          <select id="p-vendor" name="vendor_id" defaultValue={p.vendor_id} className={inputCls}>
            {options.vendors.map((v) => <option key={v.id} value={v.id}>{v.name}</option>)}
          </select>
        </div>
        <div>
          <Label htmlFor="p-brand">الماركة</Label>
          <select id="p-brand" name="brand_id" defaultValue={p.brand_id ?? ""} className={inputCls}>
            <option value="">— بلا ماركة —</option>
            {options.brands.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
          </select>
        </div>
        <div className="sm:col-span-2">
          <Label htmlFor="p-cat">التصنيف</Label>
          <select id="p-cat" name="category_id" defaultValue={p.category_id ?? ""} className={inputCls}>
            <option value="">— بلا تصنيف —</option>
            {options.categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
          </select>
        </div>
        <div>
          <Label htmlFor="p-price">السعر الأساسي (درهم)</Label>
          <input id="p-price" name="price" inputMode="decimal" required value={price} onChange={(e) => setPrice(e.target.value)} className={inputCls} />
          {aed > 0 && <p className="mt-1 text-xs text-muted">للزبونة ≈ <b>{formatSyp(customerSyp(aed, kind, options.rate))}</b></p>}
        </div>
        <div>
          <Label htmlFor="p-sale">سعر التخفيض (درهم، اختياري)</Label>
          <input id="p-sale" name="sale_price" inputMode="decimal" defaultValue={p.sale_price ?? ""} className={inputCls} />
        </div>
        <div>
          <Label htmlFor="p-kind">نوع التسعير</Label>
          <select id="p-kind" name="pricing_type" value={kind} onChange={(e) => setKind(e.target.value as "product" | "accessory")} className={inputCls}>
            <option value="product">قطعة (رسم {options.rate.product_fee_aed} د.إ)</option>
            <option value="accessory">إكسسوار (رسم {options.rate.accessory_fee_aed} د.إ)</option>
          </select>
        </div>
      </div>

      <fieldset className="grid grid-cols-2 gap-2 rounded-xl bg-background p-3 text-sm">
        <legend className="sr-only">الخيارات</legend>
        <label className="flex items-center gap-2"><input type="checkbox" name="is_active" defaultChecked={p.is_active} className="h-5 w-5" /> ظاهر بالمتجر</label>
        <label className="flex items-center gap-2"><input type="checkbox" name="is_featured" defaultChecked={p.is_featured} className="h-5 w-5" /> مميّز بالرئيسية</label>
        <label className="flex items-center gap-2"><input type="checkbox" name="allow_return" defaultChecked={p.allow_return} className="h-5 w-5" /> بيقبل إرجاع</label>
        <label className="flex items-center gap-2"><input type="checkbox" name="allow_exchange" defaultChecked={p.allow_exchange} className="h-5 w-5" /> بيقبل تبديل</label>
        <div>
          <label htmlFor="p-rd" className="text-xs text-muted">مهلة الإرجاع (يوم)</label>
          <input id="p-rd" name="return_days" inputMode="numeric" defaultValue={p.return_days ?? ""} className={`${inputCls} min-h-9 py-1`} />
        </div>
        <div>
          <label htmlFor="p-ed" className="text-xs text-muted">مهلة التبديل (يوم)</label>
          <input id="p-ed" name="exchange_days" inputMode="numeric" defaultValue={p.exchange_days ?? ""} className={`${inputCls} min-h-9 py-1`} />
        </div>
      </fieldset>

      <button type="submit" disabled={pending} className={btn.primary}><Save className="h-5 w-5" aria-hidden="true" /> {pending ? "جارٍ الحفظ…" : "حفظ"}</button>
    </form>
  );
}

export function ProductActions({ id, active }: { id: number; active: boolean }) {
  const [msg, setMsg] = useState<ActionResult>(undefined);
  const [confirm, setConfirm] = useState(false);
  const [pending, start] = useTransition();
  return (
    <div className="space-y-2">
      <FormMessage state={msg} />
      <div className="flex flex-wrap gap-2">
        <button type="button" disabled={pending} onClick={() => start(async () => setMsg(await setProductActive(id, !active)))} className={active ? btn.ghost : btn.primary}>
          {active ? "إخفاء من المتجر" : "إظهار بالمتجر"}
        </button>
        {confirm ? (
          <>
            <button type="button" disabled={pending} onClick={() => start(async () => setMsg(await deleteProduct(id)))} className={btn.danger}>تأكيد الحذف</button>
            <button type="button" onClick={() => setConfirm(false)} className={btn.ghost}>إلغاء</button>
          </>
        ) : (
          <button type="button" onClick={() => setConfirm(true)} className={btn.danger}><Trash2 className="h-5 w-5" aria-hidden="true" /> حذف</button>
        )}
      </div>
      {confirm && <p className="text-xs text-muted">إذا المنتج إله طلبات قديمة ما بينحذف، بينخفى بس.</p>}
    </div>
  );
}

// ── الألوان: صور + مقاسات + أسعار + مخزون ───────────────

type SizeRow = { id?: number; size_name: string; size_key?: string; sku: string; price: string; stock_qty: string };

export function ColorEditor({ productId, color, defaultPrice, onDone }: { productId: number; color?: ProductColor; defaultPrice: number | null; onDone?: () => void }) {
  const [name, setName] = useState(color?.name ?? "");
  const [hex, setHex] = useState(color?.hex ?? "#cccccc");
  const [rows, setRows] = useState<SizeRow[]>(
    color?.sizes.map((s) => ({ id: s.id, size_name: s.size_name, size_key: s.size_key, sku: s.sku ?? "", price: String(s.price), stock_qty: String(s.stock_qty) })) ?? [
      { size_name: "", sku: "", price: String(defaultPrice ?? ""), stock_qty: "0" },
    ],
  );
  const [removeImgs, setRemoveImgs] = useState<number[]>([]);
  const [files, setFiles] = useState<File[]>([]);
  const [msg, setMsg] = useState<ActionResult>(undefined);
  const [pending, start] = useTransition();

  const set = (i: number, k: keyof SizeRow, v: string) => setRows((r) => r.map((row, j) => (j === i ? { ...row, [k]: v } : row)));

  const submit = () =>
    start(async () => {
      const f = new FormData();
      f.set("name", name);
      f.set("hex", hex);
      if (color) {
        f.set("key", color.key);
        f.set("original_key", color.key);
      }
      rows.filter((r) => r.size_name.trim()).forEach((r, i) => {
        if (r.id) f.set(`sizes[${i}][id]`, String(r.id));
        if (r.size_key) f.set(`sizes[${i}][size_key]`, r.size_key);
        f.set(`sizes[${i}][size_name]`, r.size_name.trim());
        f.set(`sizes[${i}][sku]`, r.sku.trim());
        f.set(`sizes[${i}][price]`, r.price.replace(/[,،\s]/g, ""));
        f.set(`sizes[${i}][stock_qty]`, String(Number(r.stock_qty) || 0));
      });
      removeImgs.forEach((id, i) => f.set(`delete_images[${i}]`, String(id)));
      const small = await Promise.all(files.map(compressImage));
      small.forEach((file, i) => f.set(`images[${i}]`, file));
      const r = await saveColor(productId, f);
      setMsg(r);
      if (r?.ok) {
        setFiles([]);
        setRemoveImgs([]);
        if (!color) onDone?.();
      }
    });

  return (
    <div className="space-y-3">
      <FormMessage state={msg} />
      <div className="flex flex-wrap items-end gap-3">
        <div className="min-w-40 flex-1">
          <Label htmlFor={`c-name-${color?.key ?? "new"}`}>اسم اللون</Label>
          <input id={`c-name-${color?.key ?? "new"}`} value={name} onChange={(e) => setName(e.target.value)} placeholder="أزرق، أسود…" className={inputCls} />
        </div>
        <div>
          <Label htmlFor={`c-hex-${color?.key ?? "new"}`}>اللون</Label>
          <input id={`c-hex-${color?.key ?? "new"}`} type="color" value={hex} onChange={(e) => setHex(e.target.value)} className="h-11 w-16 rounded-xl border border-border bg-surface" />
        </div>
      </div>

      {/* الصور */}
      <div>
        <p className="mb-1 text-sm font-semibold">الصور</p>
        <div className="flex flex-wrap gap-2">
          {color?.images.map((img) => {
            const gone = removeImgs.includes(img.id);
            return (
              <div key={img.id} className={`relative h-24 w-20 overflow-hidden rounded-lg border border-border bg-white ${gone ? "opacity-30" : ""}`}>
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img src={img.url} alt="" className="h-full w-full object-cover" />
                <button
                  type="button"
                  aria-label={gone ? "تراجع عن حذف الصورة" : "حذف الصورة"}
                  onClick={() => setRemoveImgs((r) => (gone ? r.filter((x) => x !== img.id) : [...r, img.id]))}
                  className="absolute end-1 top-1 grid h-6 w-6 place-items-center rounded-full bg-black/60 text-white"
                >
                  <X className="h-4 w-4" aria-hidden="true" />
                </button>
              </div>
            );
          })}
          {files.map((file, i) => (
            <div key={`${file.name}-${i}`} className="relative grid h-24 w-20 place-items-center rounded-lg border-2 border-dashed border-brand-400 bg-brand-50 p-1 text-center text-[10px] text-brand-800 dark:bg-white/5 dark:text-brand-100">
              {file.name}
              <button type="button" aria-label="شيل الصورة" onClick={() => setFiles((f) => f.filter((_, j) => j !== i))} className="absolute end-1 top-1 grid h-6 w-6 place-items-center rounded-full bg-black/60 text-white">
                <X className="h-4 w-4" aria-hidden="true" />
              </button>
            </div>
          ))}
          <label className="grid h-24 w-20 cursor-pointer place-items-center rounded-lg border-2 border-dashed border-border text-muted hover:border-brand-400 hover:text-brand-600">
            <ImagePlus className="h-6 w-6" aria-hidden="true" />
            <span className="sr-only">إضافة صور</span>
            <input type="file" accept="image/*" multiple className="sr-only" onChange={(e) => setFiles((f) => [...f, ...Array.from(e.target.files ?? [])])} />
          </label>
        </div>
      </div>

      {/* المقاسات */}
      <div className="overflow-x-auto">
        <table className="w-full min-w-[480px] text-sm">
          <thead>
            <tr className="text-muted">
              <th className="p-1 text-start font-semibold">المقاس</th>
              <th className="p-1 text-start font-semibold">SKU</th>
              <th className="p-1 text-start font-semibold">السعر (د.إ)</th>
              <th className="p-1 text-start font-semibold">المخزون</th>
              <th className="p-1"><span className="sr-only">حذف</span></th>
            </tr>
          </thead>
          <tbody>
            {rows.map((r, i) => (
              <tr key={r.id ?? `n${i}`}>
                <td className="p-1"><input aria-label="المقاس" value={r.size_name} onChange={(e) => set(i, "size_name", e.target.value)} placeholder="S، 38، 3-6M" className={`${inputCls} min-h-9 py-1`} /></td>
                <td className="p-1"><input aria-label="SKU" value={r.sku} onChange={(e) => set(i, "sku", e.target.value)} dir="ltr" className={`${inputCls} min-h-9 py-1`} /></td>
                <td className="p-1"><input aria-label="السعر" value={r.price} onChange={(e) => set(i, "price", e.target.value)} inputMode="decimal" className={`${inputCls} min-h-9 py-1`} /></td>
                <td className="p-1">
                  <input aria-label="المخزون" value={r.stock_qty} onChange={(e) => set(i, "stock_qty", e.target.value)} inputMode="numeric" className={`${inputCls} min-h-9 py-1 ${Number(r.stock_qty) <= 0 ? "border-red-400 text-red-600" : ""}`} />
                </td>
                <td className="p-1">
                  <button type="button" aria-label="حذف المقاس" onClick={() => setRows((rs) => rs.filter((_, j) => j !== i))} className="grid h-9 w-9 place-items-center rounded-lg text-red-600 hover:bg-red-50 dark:hover:bg-red-950">
                    <Trash2 className="h-4 w-4" aria-hidden="true" />
                  </button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
        <button type="button" onClick={() => setRows((r) => [...r, { size_name: "", sku: "", price: r[r.length - 1]?.price ?? String(defaultPrice ?? ""), stock_qty: "0" }])} className="mt-1 text-sm font-bold text-brand-600">
          + مقاس
        </button>
      </div>

      <button type="button" disabled={pending || !name.trim()} onClick={submit} className={btn.primary}>
        <Save className="h-5 w-5" aria-hidden="true" /> {pending ? "جارٍ الحفظ والرفع…" : "حفظ اللون"}
      </button>
    </div>
  );
}

export function ColorCard({ productId, color, defaultPrice }: { productId: number; color: ProductColor; defaultPrice: number | null }) {
  const [msg, setMsg] = useState<ActionResult>(undefined);
  const [confirm, setConfirm] = useState(false);
  const [pending, start] = useTransition();
  const stock = color.sizes.reduce((n, s) => n + s.stock_qty, 0);

  return (
    <details className="group rounded-2xl border border-border bg-surface">
      <summary className="flex cursor-pointer list-none items-center gap-3 p-3">
        <span className="h-6 w-6 shrink-0 rounded-full border border-border" style={{ background: color.hex ?? "#ddd" }} aria-hidden="true" />
        <span className="flex-1 font-bold">{color.name}</span>
        <span className="text-sm text-muted">{color.images.length} صورة · {color.sizes.length} مقاس · مخزون {stock}</span>
      </summary>
      <div className="space-y-3 border-t border-border p-3">
        <ColorEditor productId={productId} color={color} defaultPrice={defaultPrice} />
        <FormMessage state={msg} />
        {confirm ? (
          <div className="flex gap-2">
            <button type="button" disabled={pending} onClick={() => start(async () => setMsg(await deleteColor(productId, color.key)))} className={btn.danger}>تأكيد حذف اللون وكل مقاساته</button>
            <button type="button" onClick={() => setConfirm(false)} className={btn.ghost}>إلغاء</button>
          </div>
        ) : (
          <button type="button" onClick={() => setConfirm(true)} className={btn.danger}><Trash2 className="h-4 w-4" aria-hidden="true" /> حذف اللون</button>
        )}
      </div>
    </details>
  );
}

export function NewColor({ productId, defaultPrice }: { productId: number; defaultPrice: number | null }) {
  const [open, setOpen] = useState(false);
  if (!open) {
    return <button type="button" onClick={() => setOpen(true)} className={btn.gold}><Plus className="h-5 w-5" aria-hidden="true" /> لون جديد</button>;
  }
  return (
    <div className="rounded-2xl border-2 border-brand-400 bg-surface p-3">
      <ColorEditor productId={productId} defaultPrice={defaultPrice} onDone={() => setOpen(false)} />
      <button type="button" onClick={() => setOpen(false)} className={`${btn.ghost} mt-2`}>إلغاء</button>
    </div>
  );
}

// ── التصنيفات والماركات والمتاجر ─────────────────────────

export function CategoryRow({ c, categories }: { c?: Taxonomy["categories"][number]; categories: { id: number; name: string }[] }) {
  const [state, action, pending] = useActionState(saveCategory.bind(null, c?.id ?? null), undefined);
  return (
    <form action={action} className="flex flex-wrap items-end gap-2 py-2">
      <div className="min-w-36 flex-1">
        <label className="sr-only" htmlFor={`cat-${c?.id ?? "new"}`}>اسم التصنيف</label>
        <input id={`cat-${c?.id ?? "new"}`} name="name" required defaultValue={c?.name} placeholder="تصنيف جديد" className={`${inputCls} min-h-9 py-1`} />
      </div>
      <select name="parent_id" defaultValue={c?.parent_id ?? ""} aria-label="التصنيف الأب" className={`${inputCls} min-h-9 max-w-48 py-1`}>
        <option value="">— رئيسي —</option>
        {categories.filter((x) => x.id !== c?.id).map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}
      </select>
      {c && <label className="flex items-center gap-1 text-sm"><input type="checkbox" name="is_active" defaultChecked={c.is_active} className="h-4 w-4" /> فعّال</label>}
      {c && <span className="text-xs text-muted">{c.products} منتج</span>}
      <button type="submit" disabled={pending} className="min-h-9 rounded-lg bg-brand-600 px-3 text-sm font-bold text-white disabled:opacity-60">{c ? "حفظ" : "إضافة"}</button>
      {state && !state.ok && <p className="w-full text-xs text-red-600">{state.message}</p>}
    </form>
  );
}

export function BrandRow({ b }: { b?: Taxonomy["brands"][number] }) {
  const [state, action, pending] = useActionState(saveBrand.bind(null, b?.id ?? null), undefined);
  return (
    <form action={action} className="flex flex-wrap items-center gap-2 py-2">
      <label className="sr-only" htmlFor={`br-${b?.id ?? "new"}`}>اسم الماركة</label>
      <input id={`br-${b?.id ?? "new"}`} name="name" required defaultValue={b?.name} placeholder="ماركة جديدة" className={`${inputCls} min-h-9 flex-1 py-1`} />
      {b && <label className="flex items-center gap-1 text-sm"><input type="checkbox" name="is_active" defaultChecked={b.is_active} className="h-4 w-4" /> فعّالة</label>}
      {b && <span className="text-xs text-muted">{b.products} منتج</span>}
      <button type="submit" disabled={pending} className="min-h-9 rounded-lg bg-brand-600 px-3 text-sm font-bold text-white disabled:opacity-60">{b ? "حفظ" : "إضافة"}</button>
      {state && !state.ok && <p className="w-full text-xs text-red-600">{state.message}</p>}
    </form>
  );
}

export function VendorRow({ v }: { v: Taxonomy["vendors"][number] }) {
  const [state, action, pending] = useActionState(saveVendor.bind(null, v.id), undefined);
  return (
    <form action={action} className="grid grid-cols-1 gap-2 py-3 sm:grid-cols-[1fr_10rem_7rem_auto_auto] sm:items-end">
      <div>
        <label className="text-xs text-muted" htmlFor={`v-n-${v.id}`}>الاسم ({v.products} منتج)</label>
        <input id={`v-n-${v.id}`} name="store_name" defaultValue={v.name} className={`${inputCls} min-h-9 py-1`} />
      </div>
      <div>
        <label className="text-xs text-muted" htmlFor={`v-p-${v.id}`}>الهاتف</label>
        <input id={`v-p-${v.id}`} name="contact_phone" dir="ltr" defaultValue={v.phone ?? ""} className={`${inputCls} min-h-9 py-1 text-left`} />
      </div>
      <div>
        <label className="text-xs text-muted" htmlFor={`v-c-${v.id}`}>عمولة %</label>
        <input id={`v-c-${v.id}`} name="commission_rate" inputMode="decimal" defaultValue={v.commission_rate ?? ""} className={`${inputCls} min-h-9 py-1`} />
      </div>
      <label className="flex min-h-9 items-center gap-1 text-sm"><input type="checkbox" name="is_open" defaultChecked={v.is_open} className="h-4 w-4" /> مفتوح</label>
      <button type="submit" disabled={pending} className="min-h-9 rounded-lg bg-brand-600 px-3 text-sm font-bold text-white disabled:opacity-60">حفظ</button>
      {state && <p className={`text-xs sm:col-span-5 ${state.ok ? "text-brand-600" : "text-red-600"}`}>{state.message}</p>}
    </form>
  );
}
