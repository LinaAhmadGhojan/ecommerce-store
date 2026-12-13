"use client";

import { useActionState, useState, useTransition } from "react";
import { Banknote, ChevronDown, ImageOff, Pencil, Plus, Tag, Trash2 } from "lucide-react";
import { addItem, editItem, recordPayment, removeCustomer, removeItem, updateBasketCustomer, updateCustomerTerms } from "@/app/actions/baskets";
import { btn, FormMessage, inputCls, Label } from "@/components/ui/form";
import { CURRENCY_LABELS, CURRENCY_SHORT, PAYMENT_METHODS, type ActionResult, type BasketCustomer, type BasketItem, type Currency } from "@/lib/baskets";
import { formatNumber, formatSyp } from "@/lib/format";
import { ItemFields } from "./ItemFields";

/** صف زبونة: الملخص ظاهر، والتفاصيل (القطع، الدفعات، الإجراءات) تُفتح بالضغط. */
export function CustomerCard({ basketId, c, open: basketOpen }: { basketId: number; c: BasketCustomer; open: boolean }) {
  const [expanded, setExpanded] = useState(false);
  const [panel, setPanel] = useState<"pay" | "item" | "terms" | "info" | null>(null);
  const [editId, setEditId] = useState<number | null>(null);
  const [pending, start] = useTransition();
  const [msg, setMsg] = useState<ActionResult>(undefined);

  // تحت نسبة العربون (من الإعدادات): «بلا عربون» إن لم تدفع شيئاً، «عربون ناقص» إن دفعت أقل
  const noDeposit = c.due_syp > 0 && c.paid_syp < c.deposit_required_syp;

  const del = (fn: () => Promise<ActionResult>, confirmText: string) => {
    if (!confirm(confirmText)) return;
    start(async () => setMsg(await fn()));
  };

  return (
    <li className="rounded-2xl border border-border bg-surface">
      <button
        type="button"
        onClick={() => setExpanded((v) => !v)}
        aria-expanded={expanded}
        className="flex w-full items-center gap-3 p-4 text-start"
      >
        <div className="min-w-0 flex-1">
          <p className="truncate font-bold">
            {c.customer.name ?? "—"}{" "}
            {c.currency !== "SYP" && <span className="ms-1 rounded-full bg-brand-100 px-2 py-0.5 text-xs font-bold text-brand-800">{c.currency === "USD" ? "دولار $" : "درهم د.إ"}</span>}
            {noDeposit && <span className="ms-1 rounded-full bg-red-100 px-2 py-0.5 text-xs font-bold text-red-700">{c.paid_syp === 0 ? "بلا عربون" : "عربون ناقص"}</span>}
          </p>
          <p className="text-sm text-muted">
            {formatNumber(c.pieces)} صورة{c.customer.phone && <> · <span dir="ltr">{c.customer.phone}</span></>}
            {c.pickup_location && <> · 📍 {c.pickup_location}</>}
            {c.unpriced_items > 0 && <span className="ms-1 rounded-full bg-gold-100 px-2 py-0.5 text-xs font-bold text-gold-600">بلا سعر</span>}
          </p>
        </div>
        <div className="text-end">
          <p className="font-bold">{formatSyp(c.due_syp)}</p>
          {c.in_currency && (
            <p className="text-xs text-muted">
              {CURRENCY_SHORT[c.currency]} {formatNumber(c.in_currency.due)} · باقي {formatNumber(c.in_currency.balance)}
            </p>
          )}
          <p className={`text-sm font-semibold ${c.balance_syp > 0 ? "text-gold-600" : "text-brand-600"}`}>
            {c.balance_syp > 0 ? `باقٍ ${formatSyp(c.balance_syp)}` : "مدفوع بالكامل ✓"}
          </p>
        </div>
        <ChevronDown className={`h-5 w-5 shrink-0 text-muted transition ${expanded ? "rotate-180" : ""}`} aria-hidden="true" />
      </button>

      {expanded && (
        <div className="space-y-4 border-t border-border p-4">
          <FormMessage state={msg} />

          <a
            href={`/api/baskets/${basketId}/export/labels?customer=${c.id}`}
            className="inline-flex items-center gap-1.5 rounded-xl border border-border px-3 py-1.5 text-sm font-bold text-brand-700 hover:bg-brand-50 dark:text-brand-100"
          >
            <Tag className="h-4 w-4" aria-hidden="true" />
            ليبل {c.customer.name ?? ""}
          </a>
          <a
            href={`/api/baskets/${basketId}/export/receipts?customer=${c.id}`}
            className="ms-2 inline-flex items-center gap-1.5 rounded-xl border border-border px-3 py-1.5 text-sm font-bold text-brand-700 hover:bg-brand-50 dark:text-brand-100"
          >
            وصل
          </a>

          {/* القطع */}
          <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
            {c.items.map((it) => (
              <li key={it.id} className="overflow-hidden rounded-xl border border-border">
                <div className="relative aspect-square bg-background">
                  {it.image_url ? (
                    // eslint-disable-next-line @next/next/no-img-element
                    <img src={it.image_url} alt={it.product_name} className="h-full w-full object-cover" loading="lazy" />
                  ) : (
                    <span className="flex h-full items-center justify-center text-muted">
                      <ImageOff className="h-6 w-6" aria-hidden="true" />
                    </span>
                  )}
                  {basketOpen && (
                    <button
                      type="button"
                      disabled={pending}
                      onClick={() => del(() => removeItem(basketId, it.id), `حذف «${it.product_name}»؟`)}
                      className="absolute end-1 top-1 rounded-lg bg-white/90 p-1.5 text-red-600 shadow hover:bg-white"
                      aria-label={`حذف ${it.product_name}`}
                    >
                      <Trash2 className="h-4 w-4" />
                    </button>
                  )}
                </div>
                <div className="p-2 text-sm">
                  {editId === it.id ? (
                    <EditItemForm basketId={basketId} item={it} currency={c.currency} onDone={() => setEditId(null)} />
                  ) : (
                    <>
                      <p className="truncate font-semibold">{it.product_name}</p>
                      {c.agreed_total_syp === null && (
                        <p className="font-bold">
                          {it.price_syp !== null ? formatSyp(it.price_syp) : <span className="text-gold-600">بلا سعر</span>}
                          {it.quantity > 1 ? ` × ${it.quantity}` : ""}
                          {it.price_in_currency !== null && <span className="ms-1 text-xs font-normal text-muted">({CURRENCY_SHORT[c.currency]} {formatNumber(it.price_in_currency)})</span>}
                        </p>
                      )}
                      {it.price_aed !== null && <p className="text-muted">تكلفة {it.price_aed} د.إ</p>}
                      {basketOpen && (
                        <button type="button" onClick={() => setEditId(it.id)} className="mt-1 inline-flex items-center gap-1 text-xs font-semibold text-brand-600">
                          <Pencil className="h-3 w-3" aria-hidden="true" /> تعديل
                        </button>
                      )}
                    </>
                  )}
                </div>
              </li>
            ))}
          </ul>

          {/* الدفعات */}
          {c.payments.length > 0 && (
            <div>
              <h3 className="mb-1 text-sm font-semibold">الدفعات</h3>
              <ul className="space-y-1 text-sm">
                {c.payments.map((p) => (
                  <li key={p.id} className="flex justify-between rounded-lg bg-background px-3 py-2">
                    <span>
                      {PAYMENT_METHODS[p.method] ?? p.method}
                      {p.status !== "confirmed" && <span className="ms-2 text-gold-600">(بانتظار التأكيد)</span>}
                      {p.note && <span className="ms-2 text-muted">— {p.note}</span>}
                    </span>
                    <b>{formatSyp(p.amount_syp)}</b>
                  </li>
                ))}
              </ul>
            </div>
          )}

          {/* الإجراءات */}
          <div className="flex flex-wrap gap-2">
            <button type="button" className={btn.gold} onClick={() => setPanel(panel === "pay" ? null : "pay")}>
              <Banknote className="h-5 w-5" aria-hidden="true" />
              تسجيل دفعة
            </button>
            <button type="button" className={btn.ghost} onClick={() => setPanel(panel === "info" ? null : "info")}>
              <Pencil className="h-4 w-4" aria-hidden="true" />
              بيانات الزبونة
            </button>
            {basketOpen && (
              <>
                <button type="button" className={btn.ghost} onClick={() => setPanel(panel === "terms" ? null : "terms")}>
                  المبلغ والاستلام
                </button>
                <button type="button" className={btn.ghost} onClick={() => setPanel(panel === "item" ? null : "item")}>
                  <Plus className="h-4 w-4" aria-hidden="true" />
                  قطعة
                </button>
                <button
                  type="button"
                  disabled={pending}
                  className={btn.danger}
                  onClick={() => del(() => removeCustomer(basketId, c.id), `إزالة ${c.customer.name} وكل قطعها من السلة؟`)}
                >
                  <Trash2 className="h-4 w-4" aria-hidden="true" />
                  إزالة الزبونة
                </button>
              </>
            )}
          </div>

          {panel === "pay" && <PaymentForm basketId={basketId} c={c} onDone={() => setPanel(null)} />}
          {panel === "item" && <AddItemForm basketId={basketId} requestId={c.id} currency={c.currency} />}
          {panel === "info" && <InfoForm basketId={basketId} c={c} onDone={() => setPanel(null)} />}
          {panel === "terms" && <TermsForm basketId={basketId} c={c} onDone={() => setPanel(null)} />}
        </div>
      )}
    </li>
  );
}

function PaymentForm({ basketId, c, onDone }: { basketId: number; c: BasketCustomer; onDone: () => void }) {
  const [state, action, pending] = useActionState(async (s: ActionResult, f: FormData) => {
    const r = await recordPayment(basketId, c.id, s, f);
    if (r?.ok) onDone();
    return r;
  }, undefined);
  const id = `pay-${c.id}`;

  return (
    <form action={action} className="space-y-3 rounded-xl bg-background p-3">
      <FormMessage state={state} />
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div>
          <Label htmlFor={`${id}-amount`}>المبلغ ({CURRENCY_SHORT[c.currency]})</Label>
          <input
            id={`${id}-amount`}
            name="amount_syp"
            inputMode={c.currency === "SYP" ? "numeric" : "decimal"}
            required
            defaultValue={(c.in_currency ? c.in_currency.balance : c.balance_syp) || ""}
            aria-invalid={!!state?.errors?.amount_syp}
            className={inputCls}
          />
        </div>
        <div>
          <Label htmlFor={`${id}-method`}>الطريقة</Label>
          <select id={`${id}-method`} name="method" defaultValue="sham_cash" className={inputCls}>
            <option value="sham_cash">شام كاش</option>
            <option value="cash">نقداً</option>
          </select>
        </div>
        <div>
          <Label htmlFor={`${id}-note`}>ملاحظة</Label>
          <input id={`${id}-note`} name="note" placeholder="رقم العملية…" className={inputCls} />
        </div>
      </div>
      <button type="submit" disabled={pending} className={btn.primary}>
        {pending ? "جارٍ التسجيل…" : "تسجيل الدفعة"}
      </button>
    </form>
  );
}

function AddItemForm({ basketId, requestId, currency }: { basketId: number; requestId: number; currency: BasketCustomer["currency"] }) {
  // بعد كل إضافة ناجحة: key جديد للحقول ← تُفرَّغ معاينة الصورة للقطعة التالية
  const [round, setRound] = useState(0);
  const [state, action, pending] = useActionState(async (s: ActionResult, f: FormData) => {
    const r = await addItem(basketId, requestId, s, f);
    if (r?.ok) setRound((n) => n + 1);
    return r;
  }, undefined);

  return (
    <form action={action} className="space-y-3 rounded-xl bg-background p-3">
      <FormMessage state={state} />
      <ItemFields key={round} prefix="" index={requestId * 1000 + round} currency={currency} />
      <button type="submit" disabled={pending} className={btn.primary}>
        {pending ? "جارٍ الإضافة…" : "إضافة القطعة"}
      </button>
    </form>
  );
}

/** المبلغ الكلي للزبونة («السعر 122 الف») ومكان الاستلام */
function TermsForm({ basketId, c, onDone }: { basketId: number; c: BasketCustomer; onDone: () => void }) {
  const [state, action, pending] = useActionState(async (s: ActionResult, f: FormData) => {
    const r = await updateCustomerTerms(basketId, c.id, s, f);
    if (r?.ok) onDone();
    return r;
  }, undefined);

  return (
    <form action={action} className="space-y-3 rounded-xl bg-background p-3">
      <FormMessage state={state} />
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <div>
          <Label htmlFor={`total-${c.id}`}>المبلغ الكلي ({CURRENCY_SHORT[c.currency]})</Label>
          <input id={`total-${c.id}`} name="agreed_total_syp" inputMode={c.currency === "SYP" ? "numeric" : "decimal"} defaultValue={(c.in_currency ? c.in_currency.agreed_total : c.agreed_total_syp) ?? ""} placeholder="فارغ = مجموع أسعار القطع" className={inputCls} />
        </div>
        <div>
          <Label htmlFor={`pickup-${c.id}`}>مكان الاستلام</Label>
          <input id={`pickup-${c.id}`} name="pickup_location" defaultValue={c.pickup_location ?? ""} className={inputCls} />
        </div>
      </div>
      <button type="submit" disabled={pending} className={btn.primary}>{pending ? "جارٍ الحفظ…" : "حفظ"}</button>
    </form>
  );
}

/** اسم الزبونة وهاتفها (اختياري) وعملتها بالسلة */
function InfoForm({ basketId, c, onDone }: { basketId: number; c: BasketCustomer; onDone: () => void }) {
  const [state, action, pending] = useActionState(async (s: ActionResult, f: FormData) => {
    const r = await updateBasketCustomer(basketId, c.id, s, f);
    if (r?.ok) onDone();
    return r;
  }, undefined);

  return (
    <form action={action} className="space-y-3 rounded-xl bg-background p-3">
      <FormMessage state={state} />
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div>
          <Label htmlFor={`name-${c.id}`}>الاسم</Label>
          <input id={`name-${c.id}`} name="name" required defaultValue={c.customer.name ?? ""} className={inputCls} />
        </div>
        <div>
          <Label htmlFor={`phone-${c.id}`}>الهاتف (اختياري)</Label>
          <input id={`phone-${c.id}`} name="phone" inputMode="tel" dir="ltr" defaultValue={c.customer.phone ?? ""} aria-invalid={!!state?.errors?.phone_digits} className={`${inputCls} text-left`} />
        </div>
        <div>
          <Label htmlFor={`cur-${c.id}`}>العملة</Label>
          <select id={`cur-${c.id}`} name="currency" defaultValue={c.currency} className={inputCls}>
            {(Object.keys(CURRENCY_LABELS) as Currency[]).map((k) => (
              <option key={k} value={k}>{CURRENCY_LABELS[k]}</option>
            ))}
          </select>
        </div>
      </div>
      <p className="text-xs text-muted">تغيير العملة ما بيغيّر الأسعار المحفوظة بالليرة، بس بيغيّر عملة عرض وإدخال الأسعار والدفعات القادمة.</p>
      <button type="submit" disabled={pending} className={btn.primary}>{pending ? "جارٍ الحفظ…" : "حفظ"}</button>
    </form>
  );
}

/** تعديل قطعة بمكانها: السعر بعملة الزبونة، الكمية، الوصف، تكلفة شي إن */
function EditItemForm({ basketId, item, currency, onDone }: { basketId: number; item: BasketItem; currency: Currency; onDone: () => void }) {
  const [state, action, pending] = useActionState(async (s: ActionResult, f: FormData) => {
    const r = await editItem(basketId, item.id, s, f);
    if (r?.ok) onDone();
    return r;
  }, undefined);
  const price = currency === "SYP" ? item.price_syp : item.price_in_currency;

  return (
    <form action={action} className="space-y-1.5">
      <FormMessage state={state} />
      <input name="price_syp" aria-label={`السعر (${CURRENCY_SHORT[currency]})`} placeholder={`السعر ${CURRENCY_SHORT[currency]}`} inputMode={currency === "SYP" ? "numeric" : "decimal"} defaultValue={price ?? ""} className={`${inputCls} !min-h-9 !py-1 text-sm`} />
      <input name="quantity" type="number" min={1} aria-label="الكمية" defaultValue={item.quantity} className={`${inputCls} !min-h-9 !py-1 text-sm`} />
      <input name="price_aed" type="number" step="0.01" min={0} aria-label="تكلفة شي إن د.إ" placeholder="تكلفة د.إ" defaultValue={item.price_aed ?? ""} className={`${inputCls} !min-h-9 !py-1 text-sm`} />
      <input name="product_name" aria-label="وصف" placeholder="وصف" defaultValue={item.product_name} className={`${inputCls} !min-h-9 !py-1 text-sm`} />
      <div className="flex gap-1">
        <button type="submit" disabled={pending} className={`${btn.primary} !min-h-9 !px-3 !py-1 text-sm`}>{pending ? "…" : "حفظ"}</button>
        <button type="button" onClick={onDone} className={`${btn.ghost} !min-h-9 !px-3 !py-1 text-sm`}>إلغاء</button>
      </div>
    </form>
  );
}
