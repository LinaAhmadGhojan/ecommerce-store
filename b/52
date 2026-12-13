"use client";

import { useActionState, useRef } from "react";
import { AlertTriangle, Lock } from "lucide-react";
import { closeBasket } from "@/app/actions/baskets";
import { btn, FormMessage } from "@/components/ui/form";
import type { BasketSummary } from "@/lib/baskets";
import { formatAed, formatNumber, formatSyp } from "@/lib/format";

/** «تسكير السلة»: الزر الأبرز، ونافذة تأكيد تعرض الملخص وتمنع الأخطاء قبل أن تحدث. */
export function CloseBasket({ basketId, summary }: { basketId: number; summary: BasketSummary }) {
  const dialog = useRef<HTMLDialogElement>(null);
  const [state, action, pending] = useActionState(closeBasket.bind(null, basketId), undefined);

  const empty = summary.pieces === 0;
  const noCartons = !summary.cartons_count;
  const blocked = empty || noCartons;

  return (
    <>
      <button type="button" className={`${btn.gold} w-full text-lg sm:w-auto`} onClick={() => dialog.current?.showModal()}>
        <Lock className="h-5 w-5" aria-hidden="true" />
        تسكير السلة
      </button>

      <dialog
        ref={dialog}
        aria-labelledby="close-title"
        className="m-auto w-[min(92vw,28rem)] rounded-2xl bg-surface p-0 text-foreground shadow-2xl backdrop:bg-black/50"
      >
        <form action={action} className="space-y-4 p-5">
          <h2 id="close-title" className="text-lg font-bold">تسكير السلة؟</h2>
          <FormMessage state={state} />

          <dl className="grid grid-cols-2 gap-2 rounded-xl bg-background p-3 text-sm">
            <dt className="text-muted">الزبائن</dt>
            <dd className="font-bold">{formatNumber(summary.customers)}</dd>
            <dt className="text-muted">القطع</dt>
            <dd className="font-bold">{formatNumber(summary.pieces)}</dd>
            <dt className="text-muted">الكراتين</dt>
            <dd className="font-bold">{summary.cartons_count ?? "—"}</dd>
            <dt className="text-muted">طلبية شي إن</dt>
            <dd className="font-bold">{formatAed(summary.total_aed)}{!summary.cost_complete && " (ناقصة)"}</dd>
            <dt className="text-muted">المطلوب من الزبائن</dt>
            <dd className="font-bold">{formatSyp(summary.due_syp)}</dd>
            <dt className="text-muted">الباقي عليهن</dt>
            <dd className="font-bold text-gold-600">{formatSyp(summary.balance_syp)}</dd>
          </dl>

          {empty && <Warn>السلة فارغة — أضيفي زبونة وقطعاً أولاً.</Warn>}
          {noCartons && !empty && <Warn>أدخلي عدد الكراتين أولاً حتى يُحسب الشحن.</Warn>}
          {summary.unpriced_items > 0 && (
            <Warn soft>{summary.unpriced_items} صورة بلا سعر — حطّي مبلغ الزبونة الكلي أو سعر القطعة قبل التسكير حتى تكون المبالغ صحيحة.</Warn>
          )}
          {summary.customers_without_deposit > 0 && (
            <Warn soft>{summary.customers_without_deposit} زبونة بلا عربون. يمكنك التسكير، لكن تأكدي من الاتفاق معهن.</Warn>
          )}

          <p className="text-sm text-muted">
            بعد التسكير: تُقفل الأرقام، وتصل لكل زبونة رسالة «تم الطلب» مع الباقي والموعد المتوقع، وتُفتح سلة جديدة للطلبات اللاحقة.
          </p>

          <div className="flex gap-2">
            <button type="submit" disabled={blocked || pending} className={`${btn.gold} flex-1`}>
              {pending ? "جارٍ التسكير…" : "نعم، سكّري السلة"}
            </button>
            <button type="button" className={btn.ghost} onClick={() => dialog.current?.close()}>
              تراجع
            </button>
          </div>
        </form>
      </dialog>
    </>
  );
}

function Warn({ children, soft }: { children: React.ReactNode; soft?: boolean }) {
  return (
    <p className={`flex gap-2 rounded-xl px-3 py-2 text-sm font-semibold ${soft ? "bg-gold-100 text-gold-600" : "bg-red-50 text-red-700"}`}>
      <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
      {children}
    </p>
  );
}
