"use client";

import { useActionState, useState } from "react";
import { Pencil } from "lucide-react";
import { updateCustomer } from "@/app/actions/payments";
import { btn, FormMessage, inputCls, Label } from "@/components/ui/form";
import type { ActionResult } from "@/lib/baskets";

/** تعديل اسم الزبونة وهاتفها (مفيد للزبائن المضافات بسرعة من السلة). */
export function EditCustomer({ id, name, phone }: { id: number; name: string; phone: string | null }) {
  const [open, setOpen] = useState(false);
  const [state, action, pending] = useActionState(async (s: ActionResult, f: FormData) => {
    const r = await updateCustomer(id, s, f);
    if (r?.ok) setOpen(false);
    return r;
  }, undefined);

  if (!open) {
    return (
      <>
        <FormMessage state={state} />
        <button type="button" onClick={() => setOpen(true)} className="inline-flex items-center gap-1 text-sm font-semibold text-brand-600">
          <Pencil className="h-4 w-4" aria-hidden="true" /> تعديل البيانات
        </button>
      </>
    );
  }

  return (
    <form action={action} className="space-y-3">
      <FormMessage state={state} />
      <div>
        <Label htmlFor="c-name">الاسم</Label>
        <input id="c-name" name="name" required defaultValue={name} className={inputCls} />
      </div>
      <div>
        <Label htmlFor="c-phone">الهاتف</Label>
        <input id="c-phone" name="phone" inputMode="tel" dir="ltr" defaultValue={phone ?? ""} className={`${inputCls} text-left`} />
      </div>
      <div className="flex gap-2">
        <button type="submit" disabled={pending} className={btn.primary}>{pending ? "جارٍ الحفظ…" : "حفظ"}</button>
        <button type="button" onClick={() => setOpen(false)} className={btn.ghost}>إلغاء</button>
      </div>
    </form>
  );
}
