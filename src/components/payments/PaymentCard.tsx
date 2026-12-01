"use client";

import Link from "next/link";
import { useActionState, useState, useTransition } from "react";
import { Check, ImageOff, ShoppingBasket, X } from "lucide-react";
import { confirmPayment, rejectPayment } from "@/app/actions/payments";
import { btn, FormMessage, inputCls } from "@/components/ui/form";
import type { ActionResult } from "@/lib/baskets";
import { formatSyp, timeAgo } from "@/lib/format";

export type PaymentRow = {
  kind: "link" | "store";
  id: number;
  order_type: "links" | "store";
  order_id: number;
  reference: string;
  basket_id: number | null;
  customer: { id: number | null; name: string | null; phone: string | null };
  amount_syp: number;
  method_label: string;
  status: "submitted" | "confirmed" | "rejected";
  status_label: string;
  receipt_url: string | null;
  note: string | null;
  admin_note: string | null;
  created_at: string | null;
  reviewed_at: string | null;
};

/** بطاقة دفعة: الإيصال كبير وواضح، وتأكيد بضغطة، والرفض يطلب سبباً يصل للزبونة. */
export function PaymentCard({ p }: { p: PaymentRow }) {
  const [pending, start] = useTransition();
  const [msg, setMsg] = useState<ActionResult>(undefined);
  const [rejecting, setRejecting] = useState(false);
  const [rState, rejectAction, rPending] = useActionState(rejectPayment.bind(null, p.kind, p.id), undefined);
  const waiting = p.status === "submitted";

  return (
    <li className="overflow-hidden rounded-2xl border border-border bg-surface">
      <div className="grid grid-cols-[6rem_1fr] gap-3 p-3 sm:grid-cols-[8rem_1fr]">
        {p.receipt_url ? (
          <a href={p.receipt_url} target="_blank" rel="noopener noreferrer" className="block aspect-[3/4] overflow-hidden rounded-xl bg-background" aria-label="فتح الإيصال بحجم كامل">
            {/* eslint-disable-next-line @next/next/no-img-element */}
            <img src={p.receipt_url} alt={`إيصال ${p.reference}`} className="h-full w-full object-cover" loading="lazy" />
          </a>
        ) : (
          <span className="flex aspect-[3/4] items-center justify-center rounded-xl bg-background text-center text-xs text-muted">
            <span>
              <ImageOff className="mx-auto mb-1 h-5 w-5" aria-hidden="true" />
              بلا إيصال
            </span>
          </span>
        )}

        <div className="min-w-0 space-y-1">
          <p className="text-xl font-extrabold text-brand-800 dark:text-brand-100">{formatSyp(p.amount_syp)}</p>
          <p className="font-semibold">
            {p.customer.name ?? "—"} <span className="text-sm font-normal text-muted" dir="ltr">{p.customer.phone}</span>
          </p>
          <p className="text-sm text-muted">
            {p.method_label} ·{" "}
            <Link href={`/orders/${p.order_type}/${p.order_id}`} className="font-semibold text-brand-600" dir="ltr">
              {p.reference}
            </Link>
            {p.basket_id && (
              <Link href={`/baskets/${p.basket_id}`} className="ms-2 inline-flex items-center gap-1 text-brand-600">
                <ShoppingBasket className="h-3.5 w-3.5" aria-hidden="true" /> سلة
              </Link>
            )}{" "}
            · {timeAgo(p.created_at)}
          </p>
          {p.note && <p className="rounded-lg bg-background px-2 py-1 text-sm">«{p.note}»</p>}
          {!waiting && (
            <p className={`text-sm font-semibold ${p.status === "confirmed" ? "text-brand-600" : "text-red-600"}`}>
              {p.status_label} {p.reviewed_at && `· ${timeAgo(p.reviewed_at)}`}
              {p.admin_note && <span className="block font-normal text-muted">{p.admin_note}</span>}
            </p>
          )}
        </div>
      </div>

      {waiting && (
        <div className="space-y-2 border-t border-border p-3">
          <FormMessage state={msg ?? rState} />
          {!rejecting ? (
            <div className="flex gap-2">
              <button
                type="button"
                disabled={pending}
                onClick={() => start(async () => setMsg(await confirmPayment(p.kind, p.id)))}
                className={`${btn.primary} flex-1`}
              >
                <Check className="h-5 w-5" aria-hidden="true" />
                {pending ? "جارٍ التأكيد…" : "تأكيد الاستلام"}
              </button>
              <button type="button" onClick={() => setRejecting(true)} className={`${btn.danger} ring-1 ring-red-200`}>
                <X className="h-4 w-4" aria-hidden="true" />
                رفض
              </button>
            </div>
          ) : (
            <form action={rejectAction} className="flex flex-col gap-2 sm:flex-row">
              <label htmlFor={`reason-${p.kind}-${p.id}`} className="sr-only">سبب الرفض</label>
              <input id={`reason-${p.kind}-${p.id}`} name="reason" required autoFocus placeholder="السبب (يصل للزبونة): الإيصال غير واضح…" className={`${inputCls} flex-1`} />
              <div className="flex gap-2">
                <button type="submit" disabled={rPending} className={`${btn.primary} bg-red-600 hover:bg-red-700`}>
                  {rPending ? "…" : "تأكيد الرفض"}
                </button>
                <button type="button" onClick={() => setRejecting(false)} className={btn.ghost}>
                  تراجع
                </button>
              </div>
            </form>
          )}
        </div>
      )}
    </li>
  );
}
