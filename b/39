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

export async function saveRate(_p: ActionResult, f: FormData): Promise<ActionResult> {
  return run(
    () => panelFetch("/v1/admin/settings/rate", { method: "PUT", body: { rate: Number(s(f, "rate").replace(/,/g, "")), note: s(f, "note") || undefined } }),
    "تم حفظ سعر الصرف — يُطبَّق على السلال الجديدة.",
  );
}

export async function saveGeneral(_p: ActionResult, f: FormData): Promise<ActionResult> {
  return run(
    () => panelFetch("/v1/admin/settings/general", { method: "PUT", body: { carton_fee_aed: Number(s(f, "carton_fee_aed")), deposit_percent: Number(s(f, "deposit_percent")) } }),
    "تم الحفظ.",
  );
}

export async function saveStage(id: number, _p: ActionResult, f: FormData): Promise<ActionResult> {
  return run(
    () =>
      panelFetch(`/v1/admin/settings/stages/${id}`, {
        method: "PUT",
        body: { name: s(f, "name"), message_template: s(f, "message_template"), default_days: Number(s(f, "default_days")), is_active: f.get("is_active") === "on" },
      }),
    "تم حفظ المرحلة.",
  );
}

export async function createStaff(_p: ActionResult, f: FormData): Promise<ActionResult> {
  return run(
    () =>
      panelFetch("/v1/admin/staff", {
        method: "POST",
        body: { name: s(f, "name"), email: s(f, "email"), phone: s(f, "phone") || null, role: s(f, "role"), password: String(f.get("password") ?? "") },
      }),
    "تمت إضافة الحساب.",
  );
}

export async function updateStaff(id: number, body: Record<string, unknown>): Promise<ActionResult> {
  return run(() => panelFetch(`/v1/admin/staff/${id}`, { method: "PATCH", body }), "تم الحفظ.");
}

export async function resetStaffPassword(id: number, _p: ActionResult, f: FormData): Promise<ActionResult> {
  return run(
    () => panelFetch(`/v1/admin/staff/${id}/password`, { method: "POST", body: { password: String(f.get("password") ?? "") } }),
    "تم تغيير كلمة المرور — سيُطلب منها الدخول من جديد.",
  );
}
