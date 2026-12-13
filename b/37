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

const text = (f: FormData, k: string) => String(f.get(k) ?? "").trim() || undefined;

/** تغيير حالة طلب (متجر أو إكسبرس) — Laravel يرفض أي انتقال غير مسموح */
export async function changeStatus(type: "store" | "express", id: number, _s: ActionResult, form: FormData): Promise<ActionResult> {
  return run(
    () =>
      panelFetch(`/v1/admin/orders/${type}/${id}/status`, {
        method: "POST",
        body: { status: form.get("status"), note: text(form, "note"), failure_reason: text(form, "failure_reason") },
      }),
    "تم تحديث الحالة.",
  );
}

export async function assignDriver(id: number, _s: ActionResult, form: FormData): Promise<ActionResult> {
  return run(
    () => panelFetch(`/v1/admin/orders/store/${id}/driver`, { method: "POST", body: { driver_id: Number(form.get("driver_id")) } }),
    "تم إسناد المندوب.",
  );
}
