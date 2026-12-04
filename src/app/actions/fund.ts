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
/** «250,000» أو «٢٥٠٠٠٠» ← 250000 */
const amount = (f: FormData, k: string) =>
  Number(s(f, k).replace(/[٠-٩]/g, (d) => String("٠١٢٣٤٥٦٧٨٩".indexOf(d))).replace(/[^\d]/g, ""));

const LABEL: Record<string, string> = { deposit: "انضاف المبلغ للصندوق.", withdraw: "انسجّل السحب.", adjust: "انسجّلت الموازنة." };

export async function fundEntry(type: "deposit" | "withdraw" | "adjust", _p: ActionResult, f: FormData): Promise<ActionResult> {
  return run(
    () => panelFetch("/v1/admin/fund/entries", { method: "POST", body: { type, amount_syp: amount(f, "amount_syp"), note: s(f, "note") || null } }),
    LABEL[type],
  );
}

export async function archiveBasket(basketId: number): Promise<ActionResult> {
  return run(() => panelFetch(`/v1/admin/baskets/${basketId}/archive`, { method: "POST" }), "انأرشفت السلة.");
}

export async function addBasketShare(basketId: number, _p: ActionResult, f: FormData): Promise<ActionResult> {
  return run(
    () => panelFetch(`/v1/admin/baskets/${basketId}/fund-share`, { method: "POST", body: { amount_syp: amount(f, "amount_syp") } }),
    "انضافت حصة السلة للصندوق.",
  );
}
