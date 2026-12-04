"use server";

import { refresh } from "next/cache";
import { redirect } from "next/navigation";
import { ApiError } from "@/lib/api";
import type { ActionResult } from "@/lib/baskets";
import { panelFetch } from "@/lib/dal";

function fail(e: unknown): ActionResult {
  if (e instanceof ApiError) {
    const errors = e.errors ? Object.fromEntries(Object.entries(e.errors).map(([k, v]) => [k, v[0]])) : undefined;
    const first = errors ? Object.values(errors)[0] : undefined;
    return { ok: false, message: e.status === 422 && first ? first : e.message, errors };
  }
  throw e;
}

async function run(fn: () => Promise<unknown>, ok: string): Promise<ActionResult> {
  try {
    await fn();
  } catch (e) {
    return fail(e);
  }
  refresh();
  return { ok: true, message: ok };
}

const s = (f: FormData, k: string) => String(f.get(k) ?? "").trim();
const num = (f: FormData, k: string) => {
  const v = s(f, k).replace(/[٠-٩]/g, (d) => String("٠١٢٣٤٥٦٧٨٩".indexOf(d))).replace(/[,،\s]/g, "");
  return v === "" ? null : Number(v);
};
const id = (f: FormData, k: string) => (s(f, k) ? Number(s(f, k)) : null);
const bool = (f: FormData, k: string) => f.get(k) === "on" || f.get(k) === "1";

export async function createProduct(_p: ActionResult, f: FormData): Promise<ActionResult> {
  let newId: number;
  try {
    const res = await panelFetch<{ id: number }>("/v1/admin/catalog/products", {
      method: "POST",
      body: { name: s(f, "name"), vendor_id: id(f, "vendor_id"), category_id: id(f, "category_id"), price: num(f, "price") },
    });
    newId = res.id;
  } catch (e) {
    return fail(e);
  }
  redirect(`/store/products/${newId}?new=1`);
}

export async function updateProduct(productId: number, _p: ActionResult, f: FormData): Promise<ActionResult> {
  return run(
    () =>
      panelFetch(`/v1/admin/catalog/products/${productId}`, {
        method: "PATCH",
        body: {
          name: s(f, "name"),
          description: s(f, "description") || null,
          vendor_id: id(f, "vendor_id"),
          category_id: id(f, "category_id"),
          brand_id: id(f, "brand_id"),
          price: num(f, "price"),
          sale_price: num(f, "sale_price"),
          pricing_type: s(f, "pricing_type") || null,
          is_active: bool(f, "is_active"),
          is_featured: bool(f, "is_featured"),
          allow_return: bool(f, "allow_return"),
          allow_exchange: bool(f, "allow_exchange"),
          return_days: num(f, "return_days"),
          exchange_days: num(f, "exchange_days"),
        },
      }),
    "انحفظ المنتج.",
  );
}

export async function setProductActive(productId: number, active: boolean): Promise<ActionResult> {
  return run(() => panelFetch(`/v1/admin/catalog/products/${productId}`, { method: "PATCH", body: { is_active: active } }), active ? "صار المنتج ظاهر بالمتجر." : "انخفى المنتج.");
}

/** اللون مع صوره ومقاساته — الطلب multipart (FormData يمرّ كما هو) */
export async function saveColor(productId: number, f: FormData): Promise<ActionResult> {
  return run(() => panelFetch(`/v1/admin/catalog/products/${productId}/colors`, { method: "POST", body: f }), "انحفظ اللون.");
}

export async function deleteColor(productId: number, key: string): Promise<ActionResult> {
  return run(() => panelFetch(`/v1/admin/catalog/products/${productId}/colors/${encodeURIComponent(key)}`, { method: "DELETE" }), "انحذف اللون.");
}

export async function deleteProduct(productId: number): Promise<ActionResult> {
  let res: { deleted: boolean; message?: string };
  try {
    res = await panelFetch(`/v1/admin/catalog/products/${productId}`, { method: "DELETE" });
  } catch (e) {
    return fail(e);
  }
  if (!res.deleted) {
    refresh();
    return { ok: true, message: res.message ?? "انخفى المنتج." };
  }
  redirect("/store");
}

export async function setStock(variantId: number, qty: number): Promise<ActionResult> {
  return run(() => panelFetch(`/v1/admin/catalog/variants/${variantId}/stock`, { method: "PATCH", body: { stock_qty: qty } }), "انحفظ المخزون.");
}

export async function saveCategory(categoryId: number | null, _p: ActionResult, f: FormData): Promise<ActionResult> {
  return run(
    () =>
      panelFetch(categoryId ? `/v1/admin/catalog/categories/${categoryId}` : "/v1/admin/catalog/categories", {
        method: categoryId ? "PATCH" : "POST",
        body: { name: s(f, "name"), parent_id: id(f, "parent_id"), is_active: categoryId ? bool(f, "is_active") : true },
      }),
    categoryId ? "انحفظ التصنيف." : "انضاف التصنيف.",
  );
}

export async function saveBrand(brandId: number | null, _p: ActionResult, f: FormData): Promise<ActionResult> {
  return run(
    () =>
      panelFetch(brandId ? `/v1/admin/catalog/brands/${brandId}` : "/v1/admin/catalog/brands", {
        method: brandId ? "PATCH" : "POST",
        body: { name: s(f, "name"), is_active: brandId ? bool(f, "is_active") : true },
      }),
    brandId ? "انحفظت الماركة." : "انضافت الماركة.",
  );
}

export async function saveVendor(vendorId: number, _p: ActionResult, f: FormData): Promise<ActionResult> {
  return run(
    () =>
      panelFetch(`/v1/admin/catalog/vendors/${vendorId}`, {
        method: "PATCH",
        body: { store_name: s(f, "store_name"), contact_phone: s(f, "contact_phone") || null, is_open: bool(f, "is_open"), commission_rate: num(f, "commission_rate") },
      }),
    "انحفظ المتجر.",
  );
}
