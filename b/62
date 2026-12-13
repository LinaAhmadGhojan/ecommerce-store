"use client";

import { useActionState, useState, useTransition } from "react";
import { Minus, Plus, UserPlus, Wallet } from "lucide-react";
import { adjust, createMarketer, linkMarketer, payout, updateMarketer } from "@/app/actions/marketers";
import { btn, FormMessage, inputCls, Label } from "@/components/ui/form";
import type { ActionResult } from "@/lib/baskets";
import { formatSyp } from "@/lib/format";

export function NewMarketer() {
  const [open, setOpen] = useState(false);
  const [state, action, pending] = useActionState(async (p: ActionResult, f: FormData) => {
    const r = await createMarketer(p, f);
    if (r?.ok) setOpen(false);
    return r;
  }, undefined);

  return (
    <div className="space-y-2">
      <FormMessage state={state} />
      {!open ? (
        <button type="button" onClick={() => setOpen(true)} className={btn.gold}>
          <UserPlus className="h-5 w-5" aria-hidden="true" /> مسوّقة جديدة
        </button>
      ) : (
        <form action={action} className="grid grid-cols-1 gap-3 rounded-2xl border-2 border-brand-400 bg-surface p-4 sm:grid-cols-2">
          <div>
            <Label htmlFor="m-name">الاسم</Label>
            <input id="m-name" name="name" required className={inputCls} />
          </div>
          <div>
            <Label htmlFor="m-phone">الهاتف</Label>
            <input id="m-phone" name="phone" inputMode="tel" dir="ltr" className={`${inputCls} text-left`} />
          </div>
          <div>
            <Label htmlFor="m-code">الكود (اختياري — يُولَّد تلقائياً)</Label>
            <input id="m-code" name="code" dir="ltr" placeholder="NOUR" className={`${inputCls} text-left uppercase`} />
          </div>
          <div>
            <Label htmlFor="m-pct">النسبة %</Label>
            <input id="m-pct" name="commission_percent" type="number" step="0.5" min={0} max={50} defaultValue={5} className={inputCls} />
          </div>
          <div className="flex gap-2 sm:col-span-2">
            <button type="submit" disabled={pending} className={btn.primary}>{pending ? "جارٍ الإضافة…" : "إضافة"}</button>
            <button type="button" onClick={() => setOpen(false)} className={btn.ghost}>إلغاء</button>
          </div>
        </form>
      )}
    </div>
  );
}

export function WalletActions({ id, available }: { id: number; available: number }) {
  const [panel, setPanel] = useState<"payout" | "adjust" | null>(null);
  const [pState, payoutAction, pPending] = useActionState(async (p: ActionResult, f: FormData) => {
    const r = await payout(id, p, f);
    if (r?.ok) setPanel(null);
    return r;
  }, undefined);
  const [aState, adjustAction, aPending] = useActionState(async (p: ActionResult, f: FormData) => {
    const r = await adjust(id, p, f);
    if (r?.ok) setPanel(null);
    return r;
  }, undefined);

  return (
    <div className="space-y-3">
      <FormMessage state={pState ?? aState} />
      <div className="flex flex-wrap gap-2">
        <button type="button" disabled={available <= 0} onClick={() => setPanel(panel === "payout" ? null : "payout")} className={btn.gold}>
          <Wallet className="h-5 w-5" aria-hidden="true" /> تسجيل سحب
        </button>
        <button type="button" onClick={() => setPanel(panel === "adjust" ? null : "adjust")} className={btn.ghost}>تصحيح</button>
      </div>

      {panel === "payout" && (
        <form action={payoutAction} className="grid grid-cols-1 gap-3 rounded-xl bg-background p-3 sm:grid-cols-3">
          <div>
            <Label htmlFor="po-amount">المبلغ (المتاح {formatSyp(available)})</Label>
            <input id="po-amount" name="amount_syp" inputMode="numeric" required defaultValue={available} className={inputCls} />
          </div>
          <div>
            <Label htmlFor="po-method">الطريقة</Label>
            <select id="po-method" name="method" defaultValue="sham_cash" className={inputCls}>
              <option value="sham_cash">شام كاش</option>
              <option value="cash">نقداً</option>
            </select>
          </div>
          <div>
            <Label htmlFor="po-ref">رقم العملية</Label>
            <input id="po-ref" name="reference" className={inputCls} />
          </div>
          <button type="submit" disabled={pPending} className={`${btn.primary} sm:col-span-3`}>{pPending ? "جارٍ التسجيل…" : "تأكيد السحب"}</button>
        </form>
      )}

      {panel === "adjust" && (
        <form action={adjustAction} className="space-y-3 rounded-xl bg-background p-3">
          <div className="flex gap-2">
            <label className="flex flex-1 items-center justify-center gap-1 rounded-xl border border-border p-2 has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50 dark:has-[:checked]:bg-brand-900">
              <input type="radio" name="direction" value="plus" defaultChecked className="sr-only" /> <Plus className="h-4 w-4" aria-hidden="true" /> إضافة لها
            </label>
            <label className="flex flex-1 items-center justify-center gap-1 rounded-xl border border-border p-2 has-[:checked]:border-red-500 has-[:checked]:bg-red-50 dark:has-[:checked]:bg-red-950">
              <input type="radio" name="direction" value="minus" className="sr-only" /> <Minus className="h-4 w-4" aria-hidden="true" /> خصم
            </label>
          </div>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-[10rem_1fr]">
            <div>
              <Label htmlFor="ad-amount">المبلغ</Label>
              <input id="ad-amount" name="amount_syp" inputMode="numeric" required className={inputCls} />
            </div>
            <div>
              <Label htmlFor="ad-reason">السبب (يُحفظ باسمك)</Label>
              <input id="ad-reason" name="reason" required minLength={3} className={inputCls} />
            </div>
          </div>
          <button type="submit" disabled={aPending} className={btn.primary}>{aPending ? "…" : "تسجيل التصحيح"}</button>
        </form>
      )}
    </div>
  );
}

export function ActiveToggle({ id, active, percent }: { id: number; active: boolean; percent: number }) {
  const [pending, start] = useTransition();
  const [msg, setMsg] = useState<ActionResult>(undefined);

  return (
    <div className="space-y-2">
      <FormMessage state={msg} />
      <div className="flex flex-wrap items-end gap-2">
        <form
          action={(f) => start(async () => setMsg(await updateMarketer(id, { commission_percent: Number(f.get("pct")) })))}
          className="flex items-end gap-2"
        >
          <div>
            <Label htmlFor="pct">النسبة %</Label>
            <input key={percent} id="pct" name="pct" type="number" step="0.5" min={0} max={50} defaultValue={percent} className={`${inputCls} w-24`} />
          </div>
          <button type="submit" disabled={pending} className={btn.ghost}>حفظ النسبة</button>
        </form>
        <button
          type="button"
          disabled={pending}
          onClick={() => start(async () => setMsg(await updateMarketer(id, { is_active: !active })))}
          className={active ? btn.danger : btn.ghost}
        >
          {active ? "إيقاف المسوّقة" : "تفعيل"}
        </button>
      </div>
      <p className="text-xs text-muted">النسبة الجديدة تُطبَّق على الطلبات القادمة فقط. المسوّقة الموقوفة لا تُسجَّل لها عمولات جديدة.</p>
    </div>
  );
}

/** في ملف الزبونة: من جلبها؟ */
export function CustomerMarketer({ customerId, current, options, canChange }: { customerId: number; current: { id: number; name: string; code: string } | null; options: { id: number; name: string; code: string }[]; canChange: boolean }) {
  const [state, action, pending] = useActionState(linkMarketer.bind(null, customerId), undefined);
  const locked = !!current && !canChange;

  return (
    <form action={action} className="space-y-2">
      <FormMessage state={state} />
      <Label htmlFor="marketer_id">المسوّقة التي جلبتها</Label>
      <div className="flex gap-2">
        {/* key = القيمة المحفوظة: بعد الحفظ يُعاد بناء الحقل بالقيمة الجديدة بدل أن يرجع React للقديمة */}
        <select key={current?.id ?? "none"} id="marketer_id" name="marketer_id" defaultValue={current?.id ?? ""} disabled={locked} className={`${inputCls} flex-1`}>
          <option value="">— بلا مسوّقة —</option>
          {options.map((m) => (
            <option key={m.id} value={m.id}>{m.name} ({m.code})</option>
          ))}
        </select>
        {!locked && <button type="submit" disabled={pending} className={btn.primary}>حفظ</button>}
      </div>
      {locked && <p className="text-xs text-muted">مربوطة بـ {current?.name} — تغييرها للمديرة فقط.</p>}
    </form>
  );
}
