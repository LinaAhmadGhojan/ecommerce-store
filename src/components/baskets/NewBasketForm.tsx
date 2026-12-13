"use client";

import { useActionState, useState } from "react";
import { Plus } from "lucide-react";
import { createBasket } from "@/app/actions/baskets";
import { btn, FormMessage, inputCls, Label } from "@/components/ui/form";

/** «سلة جديدة»: الاسم والتاريخان + سعر الدرهم (إلزامي): كل تسعير السلة بيمشي عليه. */
export function NewBasketForm({ today, inWeek, rate }: { today: string; inWeek: string; rate: number | null }) {
  const [open, setOpen] = useState(false);
  const [state, action, pending] = useActionState(createBasket, undefined);

  if (!open) {
    return (
      <button type="button" className={btn.gold} onClick={() => setOpen(true)}>
        <Plus className="h-5 w-5" aria-hidden="true" />
        سلة جديدة
      </button>
    );
  }

  return (
    <form action={action} className="w-full space-y-3 rounded-2xl border border-border bg-surface p-4 sm:max-w-xl">
      <FormMessage state={state} />
      <div>
        <Label htmlFor="title">اسم السلة (اختياري)</Label>
        <input id="title" name="title" placeholder="مثلاً: سلة شي إن — بداية كانون" className={inputCls} />
      </div>
      <div className="grid grid-cols-2 gap-3">
        <div>
          <Label htmlFor="starts_at">من</Label>
          <input id="starts_at" name="starts_at" type="date" defaultValue={today} className={inputCls} />
        </div>
        <div>
          <Label htmlFor="ends_at">إلى</Label>
          <input id="ends_at" name="ends_at" type="date" defaultValue={inWeek} className={inputCls} />
        </div>
      </div>
      <div>
        <Label htmlFor="exchange_rate">سعر الدرهم (ل.س لكل 1 د.إ) — إلزامي</Label>
        <input
          id="exchange_rate"
          name="exchange_rate"
          type="number"
          inputMode="decimal"
          step="any"
          min={0.0001}
          required
          defaultValue={rate ?? ""}
          aria-invalid={!!state?.errors?.exchange_rate}
          placeholder="مثلاً 38"
          className={inputCls}
        />
        <p className="mt-1 text-xs text-muted">
          كل أسعار هالسلة بتتحسب على هالسعر (والدولار = سعر الدرهم × 3.6725). بتقدري تعدّليه لحد ما تسكّري السلة. رسم القطعة وسعر الكرتون من الإعدادات.
        </p>
      </div>
      <div className="flex gap-2">
        <button type="submit" disabled={pending} className={btn.primary}>
          {pending ? "جارٍ الإنشاء…" : "إنشاء السلة"}
        </button>
        <button type="button" className={btn.ghost} onClick={() => setOpen(false)}>
          إلغاء
        </button>
      </div>
    </form>
  );
}
