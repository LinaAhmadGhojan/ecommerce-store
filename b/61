"use client";

import { useActionState, useState, useTransition } from "react";
import { Archive, Minus, Plus, Scale } from "lucide-react";
import { addBasketShare, archiveBasket, fundEntry } from "@/app/actions/fund";
import { btn, FormMessage, inputCls, Label } from "@/components/ui/form";
import type { ActionResult } from "@/lib/baskets";
import { formatSyp } from "@/lib/format";

type Kind = "deposit" | "withdraw" | "adjust";

const KINDS: { kind: Kind; label: string; icon: typeof Plus; amountLabel: string; noteLabel: string; noteRequired: boolean }[] = [
  { kind: "deposit", label: "إضافة", icon: Plus, amountLabel: "المبلغ (ل.س)", noteLabel: "ملاحظة (اختياري)", noteRequired: false },
  { kind: "withdraw", label: "سحب", icon: Minus, amountLabel: "المبلغ (ل.س)", noteLabel: "السبب", noteRequired: true },
  { kind: "adjust", label: "موازنة", icon: Scale, amountLabel: "الرصيد الفعلي المعدود (ل.س)", noteLabel: "السبب", noteRequired: true },
];

/** إضافة / سحب / موازنة — كل حركة قيد جديد، والقديم ما بيتعدّل */
export function FundActions({ balance }: { balance: number }) {
  const [kind, setKind] = useState<Kind | null>(null);
  const [state, action, pending] = useActionState(async (p: ActionResult, f: FormData) => {
    if (!kind) return p;
    const r = await fundEntry(kind, p, f);
    if (r?.ok) setKind(null);
    return r;
  }, undefined);
  const k = KINDS.find((x) => x.kind === kind);

  return (
    <div className="space-y-3">
      <FormMessage state={state} />
      <div className="flex flex-wrap gap-2">
        {KINDS.map(({ kind: id, label, icon: Icon }) => (
          <button
            key={id}
            type="button"
            onClick={() => setKind(kind === id ? null : id)}
            aria-pressed={kind === id}
            className={kind === id ? btn.primary : id === "deposit" ? btn.gold : btn.ghost}
          >
            <Icon className="h-5 w-5" aria-hidden="true" /> {label}
          </button>
        ))}
      </div>

      {k && (
        <form key={k.kind} action={action} className="space-y-3 rounded-xl bg-background p-3">
          <div>
            <Label htmlFor="f-amount">{k.amountLabel}</Label>
            <input id="f-amount" name="amount_syp" inputMode="numeric" required autoFocus placeholder={k.kind === "adjust" ? String(balance) : "250000"} className={inputCls} />
            {k.kind === "withdraw" && <p className="mt-1 text-xs text-muted">الرصيد الحالي {formatSyp(balance)}</p>}
            {k.kind === "adjust" && <p className="mt-1 text-xs text-muted">الرصيد بالدفتر {formatSyp(balance)} — بينسجّل الفرق بس.</p>}
          </div>
          <div>
            <Label htmlFor="f-note">{k.noteLabel}</Label>
            <input id="f-note" name="note" required={k.noteRequired} maxLength={255} className={inputCls} />
          </div>
          <div className="flex gap-2">
            <button type="submit" disabled={pending} className={btn.primary}>{pending ? "جارٍ الحفظ…" : "حفظ"}</button>
            <button type="button" onClick={() => setKind(null)} className={btn.ghost}>إلغاء</button>
          </div>
        </form>
      )}
    </div>
  );
}

export type ArchivePreview = {
  collected_syp: number;
  cost_syp: number;
  cost_known: boolean;
  profit_syp: number;
  share_syp: number;
  percent: number;
  owing: { name: string; balance: number }[];
  balance_syp: number;
  archived_at: string | null;
  is_open: boolean;
  share_added: boolean;
};

/** بطاقة الأرشفة بصفحة السلة: الربح الفعلي ← أرشفة ← حصة الصندوق (بتأكيد المديرة) */
export function ArchivePanel({ basketId, p }: { basketId: number; p: ArchivePreview }) {
  const [msg, setMsg] = useState<ActionResult>(undefined);
  const [confirming, setConfirming] = useState(false);
  const [pendingArchive, start] = useTransition();
  const [shareState, shareAction, sharePending] = useActionState(addBasketShare.bind(null, basketId), undefined);

  const profit = p.profit_syp;

  return (
    <section className="space-y-3 rounded-2xl border border-border bg-surface p-4">
      <h2 className="flex items-center gap-2 font-bold text-brand-800 dark:text-brand-100">
        <Archive className="h-5 w-5 text-brand-600" aria-hidden="true" />
        {p.archived_at ? "السلة مؤرشفة" : "الأرشفة والربح"}
      </h2>
      <FormMessage state={msg ?? shareState} />

      <dl className="grid grid-cols-2 gap-2 text-sm">
        <dt className="text-muted">انقبض من الزبائن</dt>
        <dd className="text-end font-bold">{formatSyp(p.collected_syp)}</dd>
        <dt className="text-muted">التكلفة (شي إن + الكراتين)</dt>
        <dd className="text-end font-bold">{formatSyp(p.cost_syp)}</dd>
        <dt className="text-muted">{profit >= 0 ? "الربح" : "خسارة"}</dt>
        <dd className={`text-end text-lg font-extrabold ${profit >= 0 ? "text-brand-600" : "text-red-600"}`}>{formatSyp(Math.abs(profit))}</dd>
      </dl>

      {!p.cost_known && (
        <p className="rounded-xl bg-gold-100 px-3 py-2 text-sm font-semibold text-gold-600">سعر طلبية شي إن ما انكتب — الربح مو دقيق. حطّيه بخانة «طلبية شي إن والشحن».</p>
      )}
      {p.owing.length > 0 && !p.archived_at && (
        <div className="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-200">
          <p className="font-bold">لسا في {p.owing.length} زبونة عليهن باقي ({formatSyp(p.balance_syp)}):</p>
          <ul className="mt-1 list-inside list-disc">
            {p.owing.slice(0, 8).map((o) => (
              <li key={o.name}>{o.name} — {formatSyp(o.balance)}</li>
            ))}
          </ul>
          <p className="mt-1 text-xs">الربح محسوب من يلي انقبض فعلاً.</p>
        </div>
      )}

      {!p.archived_at && !p.is_open && (
        confirming ? (
          <div className="flex flex-wrap gap-2">
            <button
              type="button"
              disabled={pendingArchive}
              onClick={() => start(async () => { setMsg(await archiveBasket(basketId)); setConfirming(false); })}
              className={btn.primary}
            >
              {pendingArchive ? "جارٍ الأرشفة…" : "✅ نعم، أرشفي"}
            </button>
            <button type="button" onClick={() => setConfirming(false)} className={btn.ghost}>إلغاء</button>
          </div>
        ) : (
          <button type="button" onClick={() => setConfirming(true)} className={btn.gold}>
            <Archive className="h-5 w-5" aria-hidden="true" /> أرشفة السلة
          </button>
        )
      )}

      {p.archived_at && !p.share_added && p.share_syp > 0 && (
        <form action={shareAction} className="space-y-2 rounded-xl bg-background p-3">
          <Label htmlFor="share">حصة الصندوق ({p.percent}% من الربح) — عدّليها إذا بدك</Label>
          <input id="share" name="amount_syp" inputMode="numeric" defaultValue={p.share_syp} className={inputCls} />
          <button type="submit" disabled={sharePending} className={btn.primary}>{sharePending ? "جارٍ الإضافة…" : "ضيفيها للصندوق"}</button>
        </form>
      )}
      {p.share_added && <p className="text-sm font-semibold text-brand-600">✓ حصة هالسلة انضافت للصندوق.</p>}
    </section>
  );
}
