"use client";

import { useActionState, useState } from "react";
import { Truck } from "lucide-react";
import { assignDriver, changeStatus } from "@/app/actions/orders";
import { btn, FormMessage, inputCls, Label } from "@/components/ui/form";
import { DESTRUCTIVE, type OrderDetail } from "@/lib/orders";

/**
 * أزرار الحالة التالية المسموحة فقط (كما يحددها Laravel). الإلغاء والإرجاع وتعذّر التسليم تطلب تأكيداً،
 * وتعذّر التسليم يطلب سبباً.
 */
export function StatusActions({ d }: { d: OrderDetail }) {
  const type = d.type as "store" | "express";
  const [chosen, setChosen] = useState<string | null>(null);
  const [state, action, pending] = useActionState(async (s: Parameters<typeof changeStatus>[2], f: FormData) => {
    const r = await changeStatus(type, d.order.id, s, f);
    if (r?.ok) setChosen(null);
    return r;
  }, undefined);

  if (d.next.length === 0) {
    return <p className="text-sm text-muted">لا خطوات تالية — الطلب منتهٍ.</p>;
  }

  const pick = d.next.find((n) => n.status === chosen);

  return (
    <div className="space-y-3">
      <FormMessage state={state} />
      <div className="flex flex-wrap gap-2">
        {d.next.map((n) => (
          <button
            key={n.status}
            type="button"
            onClick={() => setChosen(n.status)}
            aria-pressed={chosen === n.status}
            className={DESTRUCTIVE.has(n.status) ? `${btn.danger} ring-1 ring-red-200` : chosen === n.status ? btn.primary : btn.ghost}
          >
            {n.label}
          </button>
        ))}
      </div>

      {pick && (
        <form action={action} className="space-y-3 rounded-xl bg-background p-3">
          <input type="hidden" name="status" value={pick.status} />
          {pick.status === "failed_delivery" && d.failure_reasons && (
            <div>
              <Label htmlFor="failure_reason">السبب</Label>
              <select id="failure_reason" name="failure_reason" required defaultValue="" className={inputCls}>
                <option value="" disabled>اختاري السبب</option>
                {d.failure_reasons.map((r) => (
                  <option key={r.key} value={r.key}>
                    {r.label}
                  </option>
                ))}
              </select>
            </div>
          )}
          <div>
            <Label htmlFor="status-note">ملاحظة (اختياري)</Label>
            <input id="status-note" name="note" placeholder="رقم البوليصة، اسم شركة الشحن…" className={inputCls} />
          </div>
          <div className="flex gap-2">
            <button type="submit" disabled={pending} className={DESTRUCTIVE.has(pick.status) ? `${btn.primary} bg-red-600 hover:bg-red-700` : btn.primary}>
              {pending ? "جارٍ الحفظ…" : `تأكيد: ${pick.label}`}
            </button>
            <button type="button" className={btn.ghost} onClick={() => setChosen(null)}>
              تراجع
            </button>
          </div>
          <p className="text-xs text-muted">الزبونة تُبلَّغ بالتغيير تلقائياً.</p>
        </form>
      )}
    </div>
  );
}

export function DriverPicker({ orderId, current, drivers }: { orderId: number; current: OrderDetail["driver"]; drivers: { id: number; name: string; phone: string | null; active_orders: number }[] }) {
  const [state, action, pending] = useActionState(assignDriver.bind(null, orderId), undefined);

  if (drivers.length === 0) {
    return <p className="text-sm text-muted">لا يوجد مندوبون فعّالون بعد.</p>;
  }

  return (
    <form action={action} className="space-y-2">
      <FormMessage state={state} />
      <Label htmlFor="driver_id">المندوب</Label>
      <div className="flex gap-2">
        <select key={current?.id ?? "none"} id="driver_id" name="driver_id" required defaultValue={current?.id ?? ""} className={`${inputCls} flex-1`}>
          <option value="" disabled>اختاري مندوباً</option>
          {drivers.map((dr) => (
            <option key={dr.id} value={dr.id}>
              {dr.name} — {dr.active_orders} طلب حالي
            </option>
          ))}
        </select>
        <button type="submit" disabled={pending} className={btn.primary}>
          <Truck className="h-4 w-4" aria-hidden="true" />
          {current ? "تغيير" : "إسناد"}
        </button>
      </div>
    </form>
  );
}
