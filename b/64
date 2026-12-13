"use client";

import { useActionState } from "react";
import { changeStatus } from "@/app/actions/orders";

/** زر الخطوة التالية الأساسية على بطاقة التوصيل — ضغطة واحدة (التفاصيل والخيارات الأخرى في صفحة الطلب). */
export function QuickStep({ orderId, status, label }: { orderId: number; status: string; label: string }) {
  const [state, action, pending] = useActionState(changeStatus.bind(null, "store", orderId), undefined);

  return (
    <form action={action}>
      <input type="hidden" name="status" value={status} />
      <button
        type="submit"
        disabled={pending}
        className="min-h-10 w-full rounded-lg bg-brand-600 px-3 text-sm font-bold text-white transition hover:bg-brand-800 disabled:opacity-60"
      >
        {pending ? "…" : label}
      </button>
      {state && !state.ok && <p role="alert" className="mt-1 text-xs font-semibold text-red-600">{state.message}</p>}
    </form>
  );
}
