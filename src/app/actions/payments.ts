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

export async function confirmPayment(kind: "link" | "store", id: number): Promise<ActionResult> {
  return run(() => panelFetch(`/v1/admin/payments/${kind}/${id}/confirm`, { method: "POST" }), "تم التأكيد ✓");
}

export async function rejectPayment(kind: "link" | "store", id: number, _s: ActionResult, form: FormData): Promise<ActionResult> {
  return run(
    () => panelFetch(`/v1/admin/payments/${kind}/${id}/reject`, { method: "POST", body: { reason: String(form.get("reason") ?? "").trim() } }),
    "تم الرفض وإبلاغ الزبونة.",
  );
}

export async function updateCustomer(id: number, _s: ActionResult, form: FormData): Promise<ActionResult> {
  return run(
    () =>
      panelFetch(`/v1/admin/customers/${id}`, {
        method: "PATCH",
        body: { name: String(form.get("name") ?? "").trim(), phone: String(form.get("phone") ?? "").trim() || null },
      }),
    "تم حفظ بيانات الزبونة.",
  );
}
