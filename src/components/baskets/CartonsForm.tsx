"use client";

import { useActionState } from "react";
import { Package } from "lucide-react";
import { updateCartons } from "@/app/actions/baskets";
import { btn, FormMessage, inputCls, Label } from "@/components/ui/form";
import type { BasketSummary } from "@/lib/baskets";

/** عدد الكراتين يُدخل يدوياً — الاقتراح للمساعدة فقط، والشحن يُحسب تلقائياً. */
export function CartonsForm({ basketId, summary, locked, exchangeRate }: { basketId: number; summary: BasketSummary; locked: boolean; exchangeRate: number }) {
  const [state, action, pending] = useActionState(updateCartons.bind(null, basketId), undefined);
  const s = summary.suggested_cartons;

  return (
    <form action={action} className="space-y-3 rounded-2xl border border-border bg-surface p-4">
      <h2 className="flex items-center gap-2 font-bold text-brand-800 dark:text-brand-100">
        <Package className="h-5 w-5 text-brand-600" aria-hidden="true" />
        طلبية شي إن والشحن
      </h2>
      <FormMessage state={state} />
      {locked && <input type="hidden" name="locked" value="1" />}
      <div>
        <Label htmlFor="exchange_rate">سعر الدرهم (ل.س لكل 1 د.إ) — إلزامي</Label>
        <input
          id="exchange_rate"
          name="exchange_rate"
          type="number"
          inputMode="decimal"
          step="any"
          min={0.0001}
          required={!locked}
          disabled={locked}
          key={exchangeRate}
          defaultValue={exchangeRate}
          aria-invalid={!!state?.errors?.exchange_rate}
          className={inputCls}
        />
        <p className="mt-1 text-xs text-muted">
          عليه بيتحسب سعر الشراء بالليرة. تغييره ما بيغيّر الأسعار اللي انكتبت للزبونات بالليرة، بس بيحوّل اللي بيتكتب بعدها بالدولار/الدرهم.
        </p>
      </div>
      <div>
        <Label htmlFor="shein_total_aed">سعر طلبية شي إن (د.إ)</Label>
        <input
          id="shein_total_aed"
          name="shein_total_aed"
          type="number"
          inputMode="decimal"
          step="0.01"
          min={0}
          key={summary.shein_total_aed ?? "none"}
          defaultValue={summary.shein_total_aed ?? ""}
          placeholder="من فاتورة شي إن"
          className={inputCls}
        />
      </div>
      <div className="grid grid-cols-2 gap-3">
        <div>
          <Label htmlFor="cartons_count">عدد الكراتين</Label>
          <input
            id="cartons_count"
            name="cartons_count"
            type="number"
            inputMode="numeric"
            min={1}
            defaultValue={summary.cartons_count ?? ""}
            placeholder={s ? `${s.min}–${s.max}` : "—"}
            disabled={locked}
            aria-invalid={!!state?.errors?.cartons_count}
            className={inputCls}
          />
        </div>
        <div>
          <Label htmlFor="carton_fee_aed">سعر الكرتون (د.إ)</Label>
          <input
            id="carton_fee_aed"
            name="carton_fee_aed"
            type="number"
            inputMode="decimal"
            step="0.01"
            min={0}
            defaultValue={summary.carton_fee_aed}
            disabled={locked}
            className={inputCls}
          />
        </div>
      </div>
      <p className="text-sm text-muted">
        {s ? (
          <>
            اقتراح: <b>{s.min === s.max ? s.min : `${s.min}–${s.max}`}</b> كرتون لـ {summary.pieces} قطعة (75–100 قطعة بالكرتون).{" "}
          </>
        ) : null}
        الشحن: <b>{summary.shipping_aed} د.إ</b> · نصيب القطعة <b>{summary.shipping_share_aed} د.إ</b>
      </p>
      <button type="submit" disabled={pending} className={btn.primary}>
        {pending ? "جارٍ الحفظ…" : "حفظ وإعادة الحساب"}
      </button>
    </form>
  );
}
