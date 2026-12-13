"use server";

import { refresh } from "next/cache";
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

const base = (id: number) => `/v1/admin/baskets/${id}`;

export async function startSorting(basketId: number): Promise<ActionResult> {
  return run(() => panelFetch(`${base(basketId)}/sorting/start`, { method: "POST" }), "بلّش الفرز — انبعت إشعار للزبائن.");
}

export async function markItem(basketId: number, itemId: number, status: string, deduct?: number | null): Promise<ActionResult> {
  return run(
    () => panelFetch(`${base(basketId)}/items/${itemId}/sort`, { method: "POST", body: { status, deduct_syp: deduct ?? null } }),
    "انحفظ.",
  );
}

export async function packParcel(basketId: number, prId: number, _p: ActionResult, f: FormData): Promise<ActionResult> {
  const carrier = String(f.get("carrier") ?? "").trim();
  const waybill = String(f.get("waybill") ?? "").trim();
  return run(
    () => panelFetch(`${base(basketId)}/customers/${prId}/pack`, { method: "POST", body: { carrier: carrier || null, waybill: waybill || null } }),
    "تغلّف الطرد — اطبعي الليبل.",
  );
}

export async function unpackParcel(basketId: number, prId: number): Promise<ActionResult> {
  return run(() => panelFetch(`${base(basketId)}/customers/${prId}/pack`, { method: "DELETE" }), "انلغى التغليف.");
}
