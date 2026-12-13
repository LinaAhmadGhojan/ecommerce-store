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

const s = (f: FormData, k: string) => String(f.get(k) ?? "").trim();
const n = (f: FormData, k: string) => Number(s(f, k).replace(/[^\d.-]/g, ""));

export async function createMarketer(_p: ActionResult, f: FormData): Promise<ActionResult> {
  return run(
    () =>
      panelFetch("/v1/admin/marketers", {
        method: "POST",
        body: { name: s(f, "name"), phone: s(f, "phone") || null, code: s(f, "code") || null, commission_percent: s(f, "commission_percent") ? n(f, "commission_percent") : undefined },
      }),
    "تمت إضافة المسوّقة.",
  );
}

export async function updateMarketer(id: number, body: Record<string, unknown>): Promise<ActionResult> {
  return run(() => panelFetch(`/v1/admin/marketers/${id}`, { method: "PATCH", body }), "تم الحفظ.");
}

export async function payout(id: number, _p: ActionResult, f: FormData): Promise<ActionResult> {
  return run(
    () => panelFetch(`/v1/admin/marketers/${id}/payouts`, { method: "POST", body: { amount_syp: n(f, "amount_syp"), method: s(f, "method"), reference: s(f, "reference") || null } }),
    "تم تسجيل السحب.",
  );
}

export async function adjust(id: number, _p: ActionResult, f: FormData): Promise<ActionResult> {
  const sign = s(f, "direction") === "minus" ? -1 : 1;
  return run(
    () => panelFetch(`/v1/admin/marketers/${id}/adjustments`, { method: "POST", body: { amount_syp: sign * Math.abs(n(f, "amount_syp")), reason: s(f, "reason") } }),
    "تم تسجيل التصحيح.",
  );
}

export async function linkMarketer(customerId: number, _p: ActionResult, f: FormData): Promise<ActionResult> {
  const v = s(f, "marketer_id");
  return run(
    () => panelFetch(`/v1/admin/customers/${customerId}/marketer`, { method: "PUT", body: { marketer_id: v ? Number(v) : null } }),
    "تم ربط الزبونة بالمسوّقة.",
  );
}
