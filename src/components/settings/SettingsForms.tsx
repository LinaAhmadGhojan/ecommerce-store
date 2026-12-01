"use client";

import { useActionState, useState } from "react";
import { saveGeneral, saveRate, saveStage } from "@/app/actions/settings";
import { btn, FormMessage, inputCls, Label } from "@/components/ui/form";

export function RateForm({ rate }: { rate: number }) {
  const [state, action, pending] = useActionState(saveRate, undefined);

  return (
    <form action={action} className="space-y-3">
      <FormMessage state={state} />
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-[10rem_1fr]">
        <div>
          <Label htmlFor="rate">ليرة لكل درهم</Label>
          <input key={rate} id="rate" name="rate" inputMode="decimal" required defaultValue={rate} className={inputCls} />
        </div>
        <div>
          <Label htmlFor="rate-note">ملاحظة (اختياري)</Label>
          <input id="rate-note" name="note" placeholder="مثلاً: سعر السوق اليوم" className={inputCls} />
        </div>
      </div>
      <p className="text-xs text-muted">السلال المفتوحة تبقى على سعرها المثبّت حتى لا تتغيّر مبالغ الزبائن بعد الاتفاق.</p>
      <button type="submit" disabled={pending} className={btn.primary}>{pending ? "جارٍ الحفظ…" : "حفظ السعر الجديد"}</button>
    </form>
  );
}

export function GeneralForm({ cartonFee, deposit }: { cartonFee: number; deposit: number }) {
  const [state, action, pending] = useActionState(saveGeneral, undefined);

  return (
    <form action={action} className="space-y-3">
      <FormMessage state={state} />
      <div className="grid grid-cols-2 gap-3">
        <div>
          <Label htmlFor="carton_fee_aed">شحن الكرتون (د.إ)</Label>
          <input key={cartonFee} id="carton_fee_aed" name="carton_fee_aed" type="number" step="0.01" min={0} required defaultValue={cartonFee} className={inputCls} />
        </div>
        <div>
          <Label htmlFor="deposit_percent">العربون (%)</Label>
          <input key={deposit} id="deposit_percent" name="deposit_percent" type="number" min={0} max={100} required defaultValue={deposit} className={inputCls} />
        </div>
      </div>
      <p className="text-xs text-muted">سعر الكرتون يُثبَّت لكل سلة عند فتحها. الزبونة التي دفعت أقل من نسبة العربون تظهر «عربون ناقص» في السلة.</p>
      <button type="submit" disabled={pending} className={btn.primary}>{pending ? "جارٍ الحفظ…" : "حفظ"}</button>
    </form>
  );
}

export type Stage = { id: number; key: string; name: string; message_template: string; default_days: number; is_active: boolean };

export function StageRow({ stage, index }: { stage: Stage; index: number }) {
  const [open, setOpen] = useState(false);
  const [state, action, pending] = useActionState(async (p: Parameters<typeof saveStage>[1], f: FormData) => {
    const r = await saveStage(stage.id, p, f);
    if (r?.ok) setOpen(false);
    return r;
  }, undefined);

  return (
    <li className="py-3">
      <div className="flex items-center gap-3">
        <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-brand-100 text-sm font-bold text-brand-800">{index + 1}</span>
        <div className="min-w-0 flex-1">
          <p className={`font-semibold ${stage.is_active ? "" : "text-muted line-through"}`}>{stage.name}</p>
          <p className="truncate text-xs text-muted">{stage.default_days} يوم حتى التالية · «{stage.message_template}»</p>
        </div>
        <button type="button" onClick={() => setOpen((v) => !v)} className="text-sm font-semibold text-brand-600">
          {open ? "إغلاق" : "تعديل"}
        </button>
      </div>
      <FormMessage state={state} />
      {open && (
        <form action={action} className="mt-3 space-y-3 rounded-xl bg-background p-3">
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-[1fr_8rem]">
            <div>
              <Label htmlFor={`st-name-${stage.id}`}>الاسم</Label>
              <input id={`st-name-${stage.id}`} name="name" required defaultValue={stage.name} className={inputCls} />
            </div>
            <div>
              <Label htmlFor={`st-days-${stage.id}`}>أيام حتى التالية</Label>
              <input id={`st-days-${stage.id}`} name="default_days" type="number" min={0} max={90} required defaultValue={stage.default_days} className={inputCls} />
            </div>
          </div>
          <div>
            <Label htmlFor={`st-msg-${stage.id}`}>الرسالة للزبونة</Label>
            <textarea id={`st-msg-${stage.id}`} name="message_template" required rows={2} defaultValue={stage.message_template} className={`${inputCls} h-auto py-2`} />
            <p className="mt-1 text-xs text-muted">{"{eta}"} = الموعد المتوقع · {"{balance}"} = الباقي عليها · {"{name}"} = اسمها</p>
          </div>
          <label className="flex items-center gap-2 text-sm">
            <input type="checkbox" name="is_active" defaultChecked={stage.is_active} disabled={stage.key === "ordered"} className="h-5 w-5" />
            مفعّلة {stage.key === "ordered" && <span className="text-muted">(أساسية — تُسجَّل عند التسكير)</span>}
          </label>
          {stage.key === "ordered" && <input type="hidden" name="is_active" value="on" />}
          <button type="submit" disabled={pending} className={btn.primary}>{pending ? "جارٍ الحفظ…" : "حفظ المرحلة"}</button>
        </form>
      )}
    </li>
  );
}
