"use client";

import { useActionState, useMemo, useState, useTransition } from "react";
import { AlertTriangle, Check, HelpCircle, ImageOff, Package, PackageOpen, Printer, RotateCcw } from "lucide-react";
import { markItem, packParcel, unpackParcel } from "@/app/actions/sorting";
import { btn, FormMessage, inputCls, Label } from "@/components/ui/form";
import type { ActionResult } from "@/lib/baskets";
import { formatSyp } from "@/lib/format";

export type SortItem = { id: number; image_url: string | null; quantity: number; price_syp: number | null; sort_status: string; sort_deduct_syp: number | null };
export type SortCustomer = {
  id: number;
  seq: number;
  name: string | null;
  phone: string | null;
  pickup_location: string | null;
  due_syp: number;
  paid_syp: number;
  balance_syp: number;
  deduct_syp: number;
  credit_syp: number;
  parcel_code: string | null;
  packed_at: string | null;
  carrier: string | null;
  waybill: string | null;
  items: SortItem[];
};

const FILTERS = [
  ["todo", "لسا"],
  ["ready", "جاهزة للتغليف"],
  ["packed", "متغلّفة"],
  ["all", "الكل"],
] as const;
type Filter = (typeof FILTERS)[number][0];

const STATUS = {
  found: { label: "وصلت", icon: Check, on: "bg-brand-600 text-white", ring: "ring-brand-600" },
  missing: { label: "ناقصة", icon: HelpCircle, on: "bg-gold-400 text-brand-900", ring: "ring-gold-400" },
  damaged: { label: "تالفة", icon: AlertTriangle, on: "bg-red-600 text-white", ring: "ring-red-600" },
} as const;

const left = (c: SortCustomer) => c.items.filter((i) => i.sort_status === "pending").length;

export function SortBoard({ basketId, customers }: { basketId: number; customers: SortCustomer[] }) {
  const [filter, setFilter] = useState<Filter>("todo");
  const counts = useMemo(
    () => ({
      todo: customers.filter((c) => !c.packed_at && left(c) > 0).length,
      ready: customers.filter((c) => !c.packed_at && left(c) === 0).length,
      packed: customers.filter((c) => c.packed_at).length,
      all: customers.length,
    }),
    [customers],
  );
  const shown = customers.filter((c) =>
    filter === "all" ? true : filter === "packed" ? !!c.packed_at : filter === "ready" ? !c.packed_at && left(c) === 0 : !c.packed_at && left(c) > 0,
  );

  return (
    <div className="space-y-4">
      <nav aria-label="فلترة الزبائن" className="flex flex-wrap gap-2">
        {FILTERS.map(([id, label]) => (
          <button
            key={id}
            type="button"
            onClick={() => setFilter(id)}
            aria-pressed={filter === id}
            className={`rounded-full px-4 py-2 text-sm font-bold ${filter === id ? "bg-brand-600 text-white" : "border border-border bg-surface text-muted"}`}
          >
            {label} ({counts[id]})
          </button>
        ))}
      </nav>

      {shown.length === 0 ? (
        <p className="rounded-2xl border border-dashed border-border bg-surface p-6 text-center text-muted">
          {filter === "todo" ? "🎉 كل الزبائن انفرزوا." : "ما في زبائن هون."}
        </p>
      ) : (
        <ul className="space-y-4">
          {shown.map((c) => (
            <CustomerSort key={c.id} basketId={basketId} c={c} />
          ))}
        </ul>
      )}
    </div>
  );
}

function CustomerSort({ basketId, c }: { basketId: number; c: SortCustomer }) {
  const [msg, setMsg] = useState<ActionResult>(undefined);
  const [pending, start] = useTransition();
  const remaining = left(c);
  const packed = !!c.packed_at;

  return (
    <li className={`overflow-hidden rounded-2xl border-2 bg-surface ${packed ? "border-brand-400" : remaining === 0 ? "border-gold-400" : "border-border"}`}>
      {/* شريط الزبونة: لازم يبيّن من بعيد إنها زبونة جديدة */}
      <header className="flex flex-wrap items-center gap-3 bg-brand-900 px-4 py-3 text-white">
        <span className="grid h-10 w-10 place-items-center rounded-lg bg-gold-400 text-lg font-extrabold text-brand-900">{c.seq}</span>
        <div className="min-w-0 flex-1">
          <p className="truncate text-lg font-extrabold">{c.name ?? "—"}</p>
          <p className="text-xs text-brand-100">
            {c.phone && <span dir="ltr">{c.phone}</span>}
            {c.pickup_location && <> · 📍 {c.pickup_location}</>}
          </p>
        </div>
        <span className={`rounded-full px-3 py-1 text-xs font-bold ${packed ? "bg-brand-400 text-brand-900" : remaining === 0 ? "bg-gold-400 text-brand-900" : "bg-white/15"}`}>
          {packed ? "متغلّفة ✓" : remaining === 0 ? "جاهزة للتغليف" : `باقي ${remaining} من ${c.items.length}`}
        </span>
      </header>

      <div className="space-y-4 p-4">
        <FormMessage state={msg} />

        <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
          {c.items.map((it, k) => (
            <ItemCard
              key={it.id}
              n={`${c.seq}.${k + 1}`}
              it={it}
              locked={packed || pending}
              onMark={(status, deduct) => start(async () => setMsg(await markItem(basketId, it.id, status, deduct)))}
            />
          ))}
        </ul>

        <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-background px-3 py-2 text-sm">
          <span>المبلغ <b>{formatSyp(c.due_syp)}</b>{c.deduct_syp > 0 && <span className="text-gold-600"> (بعد خصم {formatSyp(c.deduct_syp)})</span>}</span>
          <span>المدفوع <b>{formatSyp(c.paid_syp)}</b></span>
          {c.credit_syp > 0 ? (
            <span className="font-bold text-brand-600">إلها {formatSyp(c.credit_syp)}</span>
          ) : (
            <span className={c.balance_syp > 0 ? "font-bold text-red-600" : "font-bold text-brand-600"}>{c.balance_syp > 0 ? `الباقي ${formatSyp(c.balance_syp)}` : "مدفوع ✓"}</span>
          )}
        </div>

        {packed ? (
          <div className="flex flex-wrap items-center gap-2">
            <a href={`/api/baskets/${basketId}/export/parcels?customer=${c.id}`} className={btn.primary}>
              <Printer className="h-5 w-5" aria-hidden="true" /> ليبل + وصل
            </a>
            <a href={`/api/baskets/${basketId}/export/receipts?customer=${c.id}`} className={btn.ghost}>الوصل بس</a>
            <span className="text-sm text-muted">
              الطرد <b dir="ltr" className="font-mono">{c.parcel_code}</b>
              {(c.carrier || c.waybill) && <> · {c.carrier} {c.waybill && <span dir="ltr">#{c.waybill}</span>}</>}
            </span>
            <button
              type="button"
              disabled={pending}
              onClick={() => start(async () => setMsg(await unpackParcel(basketId, c.id)))}
              className={btn.ghost}
            >
              <PackageOpen className="h-5 w-5" aria-hidden="true" /> إلغاء التغليف
            </button>
          </div>
        ) : remaining === 0 ? (
          <PackForm basketId={basketId} c={c} />
        ) : null}
      </div>
    </li>
  );
}

function ItemCard({ n, it, locked, onMark }: { n: string; it: SortItem; locked: boolean; onMark: (status: string, deduct?: number | null) => void }) {
  const s = it.sort_status as keyof typeof STATUS | "pending";
  const lost = s === "missing" || s === "damaged";
  const [deduct, setDeduct] = useState(String(it.sort_deduct_syp ?? ""));

  return (
    <li className={`overflow-hidden rounded-xl border bg-white dark:bg-surface ${s !== "pending" ? `ring-2 ${STATUS[s].ring}` : "border-border"}`}>
      <div className="relative aspect-[3/4] bg-white">
        {it.image_url ? (
          // eslint-disable-next-line @next/next/no-img-element
          <img src={it.image_url} alt={`القطعة ${n}`} className="h-full w-full object-contain" loading="lazy" />
        ) : (
          <div className="grid h-full place-items-center text-muted"><ImageOff className="h-8 w-8" aria-hidden="true" /></div>
        )}
        <span className="absolute start-2 top-2 rounded-md bg-brand-900/85 px-2 py-0.5 font-mono text-sm font-bold text-white" dir="ltr">{n}</span>
        {it.quantity > 1 && <span className="absolute end-2 top-2 rounded-md bg-gold-400 px-2 py-0.5 text-sm font-bold text-brand-900">×{it.quantity}</span>}
      </div>
      <div className="grid grid-cols-3 gap-1 p-1.5">
        {(Object.keys(STATUS) as (keyof typeof STATUS)[]).map((key) => {
          const { label, icon: Icon, on } = STATUS[key];
          return (
            <button
              key={key}
              type="button"
              disabled={locked}
              aria-pressed={s === key}
              onClick={() => onMark(s === key ? "pending" : key)}
              className={`flex min-h-11 flex-col items-center justify-center rounded-lg text-xs font-bold transition disabled:opacity-50 ${s === key ? on : "bg-background text-muted hover:text-brand-600"}`}
            >
              <Icon className="h-4 w-4" aria-hidden="true" />
              {label}
            </button>
          );
        })}
      </div>
      {lost && (
        <form
          className="flex items-end gap-1 border-t border-border p-1.5"
          onSubmit={(e) => {
            e.preventDefault();
            onMark(s, Number(deduct.replace(/[^\d]/g, "")) || 0);
          }}
        >
          <div className="min-w-0 flex-1">
            <label htmlFor={`d-${it.id}`} className="text-xs text-muted">يُخصم من مبلغها</label>
            <input id={`d-${it.id}`} value={deduct} onChange={(e) => setDeduct(e.target.value)} inputMode="numeric" disabled={locked} className={`${inputCls} min-h-9 py-1 text-sm`} />
          </div>
          <button type="submit" disabled={locked} className="min-h-9 rounded-lg bg-brand-600 px-2 text-xs font-bold text-white disabled:opacity-50">حفظ</button>
        </form>
      )}
    </li>
  );
}

function PackForm({ basketId, c }: { basketId: number; c: SortCustomer }) {
  const [state, action, pending] = useActionState(packParcel.bind(null, basketId, c.id), undefined);

  return (
    <form action={action} className="space-y-3 rounded-xl border border-gold-400 bg-gold-50 p-3 dark:bg-gold-600/10">
      <FormMessage state={state} />
      <p className="flex items-center gap-2 font-bold"><Package className="h-5 w-5 text-gold-600" aria-hidden="true" /> كل القطع انفرزت — غلّفي الطرد</p>
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <div>
          <Label htmlFor={`carrier-${c.id}`}>شركة الشحن (للمحافظات)</Label>
          <input id={`carrier-${c.id}`} name="carrier" list="carriers" defaultValue={c.carrier ?? ""} placeholder="القدموس، المفيت… أو فاضي للتوصيل بالمدينة" className={inputCls} />
          <datalist id="carriers">
            <option value="القدموس" />
            <option value="المفيت" />
          </datalist>
        </div>
        <div>
          <Label htmlFor={`waybill-${c.id}`}>رقم البوليصة</Label>
          <input id={`waybill-${c.id}`} name="waybill" dir="ltr" defaultValue={c.waybill ?? ""} className={`${inputCls} text-left`} />
        </div>
      </div>
      <button type="submit" disabled={pending} className={btn.gold}>
        <Package className="h-5 w-5" aria-hidden="true" /> {pending ? "جارٍ التغليف…" : "تغليف الطرد"}
      </button>
    </form>
  );
}

export function RestartHint() {
  return (
    <p className="flex items-center gap-1 text-xs text-muted"><RotateCcw className="h-3.5 w-3.5" aria-hidden="true" /> كبسة تانية على نفس الزر بترجّع القطعة لـ «لسا».</p>
  );
}
