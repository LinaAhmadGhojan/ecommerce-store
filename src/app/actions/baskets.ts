"use server";

import { refresh } from "next/cache";
import { redirect } from "next/navigation";
import { ApiError } from "@/lib/api";
import type { ActionResult, BasketCustomer } from "@/lib/baskets";
import { panelFetch } from "@/lib/dal";

/** يحوّل خطأ Laravel إلى رسالة + أخطاء حقول عربية جاهزة للعرض */
function fail(e: unknown): ActionResult {
  if (e instanceof ApiError) {
    const errors = e.errors
      ? Object.fromEntries(Object.entries(e.errors).map(([k, v]) => [k, v[0]]))
      : undefined;
    const first = errors ? Object.values(errors)[0] : undefined;
    return { ok: false, message: e.status === 422 && first ? first : e.message, errors };
  }
  throw e; // redirect() وأخطاء Next الداخلية تمرّ كما هي
}

async function run(fn: () => Promise<unknown>, okMessage?: string): Promise<ActionResult> {
  try {
    await fn();
  } catch (e) {
    return fail(e);
  }
  refresh();
  return { ok: true, message: okMessage };
}

const base = (id: number) => `/v1/admin/baskets/${id}`;

// ── السلة ─────────────────────────────────────────

export async function createBasket(_s: ActionResult, form: FormData): Promise<ActionResult> {
  const rate = Number(String(form.get("exchange_rate") ?? "").trim());
  if (!rate || rate <= 0) {
    return { ok: false, message: "سعر الدرهم إلزامي — أدخليه قبل إنشاء السلة.", errors: { exchange_rate: "أدخلي سعر الدرهم." } };
  }
  let id: number;
  try {
    const res = await panelFetch<{ basket: { id: number } }>("/v1/admin/baskets", {
      method: "POST",
      body: {
        title: String(form.get("title") ?? "").trim() || undefined,
        starts_at: form.get("starts_at") || undefined,
        ends_at: form.get("ends_at") || undefined,
        exchange_rate: rate,
      },
    });
    id = res.basket.id;
  } catch (e) {
    return fail(e);
  }
  redirect(`/baskets/${id}`);
}

export async function updateCartons(basketId: number, _s: ActionResult, form: FormData): Promise<ActionResult> {
  const shein = String(form.get("shein_total_aed") ?? "").trim();
  const body: Record<string, unknown> = { shein_total_aed: shein === "" ? null : Number(shein) };
  // بعد التسكير: سعر شي إن بس (الكراتين وسعر الدرهم مقفولة)
  if (form.get("locked") !== "1") {
    const rate = Number(String(form.get("exchange_rate") ?? "").trim());
    if (!rate || rate <= 0) {
      return { ok: false, message: "سعر الدرهم إلزامي.", errors: { exchange_rate: "أدخلي سعر الدرهم." } };
    }
    body.exchange_rate = rate;
    const raw = String(form.get("cartons_count") ?? "").trim();
    body.cartons_count = raw === "" ? null : Number(raw);
    const fee = String(form.get("carton_fee_aed") ?? "").trim();
    if (fee !== "") body.carton_fee_aed = Number(fee);
  }

  return run(() => panelFetch(base(basketId), { method: "PATCH", body }), "تم الحفظ وإعادة الحساب.");
}

export async function closeBasket(basketId: number): Promise<ActionResult> {
  let nextId: number | undefined;
  try {
    const res = await panelFetch<{ next_basket_id: number }>(`${base(basketId)}/close`, { method: "POST" });
    nextId = res.next_basket_id;
  } catch (e) {
    return fail(e);
  }
  refresh();
  return { ok: true, message: nextId ? `تم التسكير وإبلاغ الزبائن. فُتحت سلة جديدة للطلبات اللاحقة.` : "تم التسكير." };
}

// ── الزبائن والقطع ────────────────────────────────

/**
 * النموذج يرسل: customer_id أو (name + phone)، و items[i][price_aed|quantity|size|color|kind|product_name|image].
 * نمرّره لـ Laravel كما هو (multipart) لأن فيه صوراً.
 */
/** ينسخ النموذج لـ multipart: يحذف الحقول الفارغة، ويزيل فواصل الآلاف من الأسعار بالليرة (8,000 → 8000) */
function toMultipart(form: FormData): FormData {
  const out = new FormData();
  for (const [k, v] of form.entries()) {
    if (v instanceof File && v.size === 0) continue; // حقل صورة فارغ
    if (typeof v === "string" && v.trim() === "") continue;
    const money = typeof v === "string" && (k.endsWith("price_syp]") || k === "price_syp" || k === "agreed_total_syp");
    out.append(k, money ? String(v).replace(/[^\d.]/g, "") : v);
  }
  return out;
}

export async function addCustomer(basketId: number, _s: ActionResult, form: FormData): Promise<ActionResult> {
  const out = toMultipart(form);
  let customer: { id: number; name: string; phone: string | null } | undefined;
  let saved: BasketCustomer | undefined;
  try {
    const res = await panelFetch<{ added_customer?: { id: number; name: string; phone: string | null }; customers?: BasketCustomer[] }>(
      `${base(basketId)}/customers`,
      { method: "POST", body: out },
    );
    customer = res.added_customer;
    // طلبها كما انحفظ فعلياً بالسلة (كل قطعها ومبلغها) — لعرضه فوراً للتأكد
    saved = res.customers?.find((c) => c.customer.id === customer?.id);
  } catch (e) {
    return fail(e);
  }
  refresh();
  return { ok: true, customer, saved };
}

export async function addItem(basketId: number, requestId: number, _s: ActionResult, form: FormData): Promise<ActionResult> {
  const out = toMultipart(form);
  return run(() => panelFetch(`${base(basketId)}/customers/${requestId}/items`, { method: "POST", body: out }), "تمت إضافة القطعة.");
}

/** المبلغ الكلي المتفق عليه ومكان الاستلام لزبونة في السلة (فارغ = بلا مبلغ كلي) */
export async function updateCustomerTerms(basketId: number, requestId: number, _s: ActionResult, form: FormData): Promise<ActionResult> {
  // بعملة الزبونة: الدولار والدرهم ممكن يكون فيهم كسور
  const total = String(form.get("agreed_total_syp") ?? "").replace(/[^\d.]/g, "");
  return run(
    () =>
      panelFetch(`${base(basketId)}/customers/${requestId}`, {
        method: "PATCH",
        body: { agreed_total_syp: total ? Number(total) : null, pickup_location: String(form.get("pickup_location") ?? "").trim() || null },
      }),
    "تم الحفظ وإعادة الحساب.",
  );
}

/** بيانات الزبونة بالسلة: الاسم والهاتف والعملة */
export async function updateBasketCustomer(basketId: number, requestId: number, _s: ActionResult, form: FormData): Promise<ActionResult> {
  return run(
    () =>
      panelFetch(`${base(basketId)}/customers/${requestId}`, {
        method: "PATCH",
        body: {
          name: String(form.get("name") ?? "").trim(),
          phone: String(form.get("phone") ?? "").trim() || null,
          currency: String(form.get("currency") ?? "SYP"),
        },
      }),
    "تم حفظ بيانات الزبونة.",
  );
}

/** تعديل قطعة: السعر (بعملة الزبونة) والكمية والوصف وتكلفة شي إن */
export async function editItem(basketId: number, itemId: number, _s: ActionResult, form: FormData): Promise<ActionResult> {
  const price = String(form.get("price_syp") ?? "").replace(/[^\d.]/g, "");
  const cost = String(form.get("price_aed") ?? "").replace(/[^\d.]/g, "");
  const name = String(form.get("product_name") ?? "").trim();
  return run(
    () =>
      panelFetch(`${base(basketId)}/items/${itemId}`, {
        method: "POST",
        body: {
          price_syp: price === "" ? null : Number(price),
          price_aed: cost === "" ? null : Number(cost),
          quantity: Math.max(1, Number(form.get("quantity")) || 1),
          ...(name ? { product_name: name } : {}),
        },
      }),
    "تم تعديل القطعة.",
  );
}

export async function removeItem(basketId: number, itemId: number): Promise<ActionResult> {
  return run(() => panelFetch(`${base(basketId)}/items/${itemId}`, { method: "DELETE" }));
}

export async function removeCustomer(basketId: number, requestId: number): Promise<ActionResult> {
  return run(() => panelFetch(`${base(basketId)}/customers/${requestId}`, { method: "DELETE" }));
}

// ── الدفعات ──────────────────────────────────────

export async function recordPayment(basketId: number, requestId: number, _s: ActionResult, form: FormData): Promise<ActionResult> {
  // المبلغ بعملة الزبونة (ليرة/دولار/درهم)، والدولار والدرهم ممكن يكون فيهم كسور
  const amount = Number(String(form.get("amount_syp") ?? "").replace(/[^\d.]/g, ""));
  if (!amount) return { ok: false, message: "أدخلي المبلغ.", errors: { amount_syp: "أدخلي المبلغ." } };

  return run(
    () =>
      panelFetch(`${base(basketId)}/customers/${requestId}/payments`, {
        method: "POST",
        body: { amount_syp: amount, method: form.get("method") || "cash", note: String(form.get("note") ?? "").trim() || undefined },
      }),
    "تم تسجيل الدفعة.",
  );
}

// ── المراحل والموعد ───────────────────────────────

export async function advanceStage(basketId: number, _s: ActionResult, form: FormData): Promise<ActionResult> {
  return run(
    () =>
      panelFetch(`${base(basketId)}/stages`, {
        method: "POST",
        body: { stage: form.get("stage"), note: String(form.get("note") ?? "").trim() || undefined },
      }),
    "تم تحديث المرحلة وإبلاغ الزبائن.",
  );
}

export async function setEta(basketId: number, _s: ActionResult, form: FormData): Promise<ActionResult> {
  return run(
    () =>
      panelFetch(`${base(basketId)}/eta`, {
        method: "POST",
        body: { eta_from: form.get("eta_from"), eta_to: form.get("eta_to"), note: String(form.get("note") ?? "").trim() },
      }),
    "تم تثبيت الموعد وإبلاغ الزبائن.",
  );
}
