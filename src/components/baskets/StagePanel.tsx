"use client";

import { useActionState, useState } from "react";
import { CalendarClock, Check, Circle, Truck } from "lucide-react";
import { advanceStage, setEta } from "@/app/actions/baskets";
import { btn, FormMessage, inputCls, Label } from "@/components/ui/form";
import type { BasketDetail } from "@/lib/baskets";
import { formatRange, timeAgo } from "@/lib/format";

/** مراحل الشحن بعد التسكير: ضغطة واحدة تحدّث الموعد وتُبلغ كل الزبائن. */
export function StagePanel({ d }: { d: BasketDetail }) {
  const id = d.basket.id;
  const [state, action, pending] = useActionState(advanceStage.bind(null, id), undefined);
  const [etaOpen, setEtaOpen] = useState(false);

  const next = d.stages.find((s) => !s.done);
  const eventAt = (key: string) => d.events.filter((e) => e.stage === key).at(-1);

  return (
    <section aria-labelledby="stages-title" className="space-y-4 rounded-2xl border border-border bg-surface p-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 id="stages-title" className="flex items-center gap-2 font-bold text-brand-800 dark:text-brand-100">
          <Truck className="h-5 w-5 text-brand-600" aria-hidden="true" />
          الشحن والتتبع
        </h2>
        <p className="rounded-xl bg-brand-50 px-3 py-1 text-sm dark:bg-brand-900">
          التسليم المتوقع: <b>{formatRange(d.basket.eta_from, d.basket.eta_to)}</b>
          {d.basket.eta_note && <span className="text-muted"> ({d.basket.eta_note})</span>}
        </p>
      </div>

      <ol className="space-y-2">
        {d.stages.map((s) => {
          const ev = eventAt(s.key);
          return (
            <li key={s.key} className="flex items-center gap-3">
              {s.done ? (
                <span className="flex h-7 w-7 items-center justify-center rounded-full bg-brand-600 text-white">
                  <Check className="h-4 w-4" aria-hidden="true" />
                </span>
              ) : (
                <Circle className={`h-7 w-7 ${s.key === next?.key ? "text-gold-400" : "text-border"}`} aria-hidden="true" />
              )}
              <span className={`flex-1 ${s.done ? "font-semibold" : "text-muted"}`}>{s.name}</span>
              {ev && (
                <span className="text-xs text-muted">
                  {timeAgo(ev.at)}
                  {ev.by ? ` · ${ev.by}` : ""}
                  {ev.notified ? ` · أُبلغت ${ev.notified}` : ""}
                </span>
              )}
            </li>
          );
        })}
      </ol>

      <FormMessage state={state} />
      {next ? (
        <form action={action} className="flex flex-col gap-2 sm:flex-row">
          <input type="hidden" name="stage" value={next.key} />
          <label htmlFor="stage-note" className="sr-only">ملاحظة</label>
          <input id="stage-note" name="note" placeholder="ملاحظة (اختياري): رقم البوليصة…" className={`${inputCls} sm:flex-1`} />
          <button type="submit" disabled={pending} className={btn.primary}>
            {pending ? "جارٍ التحديث…" : `تحديث إلى: ${next.name}`}
          </button>
        </form>
      ) : (
        <p className="font-semibold text-brand-600">اكتملت كل المراحل ✓</p>
      )}

      <button type="button" className="flex items-center gap-2 text-sm font-semibold text-brand-600" onClick={() => setEtaOpen((v) => !v)}>
        <CalendarClock className="h-4 w-4" aria-hidden="true" />
        تثبيت موعد يدوياً (تأخير جمارك مثلاً)
      </button>
      {etaOpen && <EtaForm basketId={id} from={d.basket.eta_from} to={d.basket.eta_to} />}
    </section>
  );
}

function EtaForm({ basketId, from, to }: { basketId: number; from: string | null; to: string | null }) {
  const [state, action, pending] = useActionState(setEta.bind(null, basketId), undefined);

  return (
    <form action={action} className="space-y-3 rounded-xl bg-background p-3">
      <FormMessage state={state} />
      <div className="grid grid-cols-2 gap-3">
        <div>
          <Label htmlFor="eta_from">من</Label>
          <input id="eta_from" name="eta_from" type="date" required defaultValue={from ?? ""} className={inputCls} />
        </div>
        <div>
          <Label htmlFor="eta_to">إلى</Label>
          <input id="eta_to" name="eta_to" type="date" required defaultValue={to ?? ""} className={inputCls} />
        </div>
      </div>
      <div>
        <Label htmlFor="eta_note">السبب (يصل للزبائن)</Label>
        <input id="eta_note" name="note" required aria-invalid={!!state?.errors?.note} className={inputCls} />
      </div>
      <button type="submit" disabled={pending} className={btn.primary}>
        {pending ? "جارٍ الحفظ…" : "تثبيت وإبلاغ الزبائن"}
      </button>
    </form>
  );
}
