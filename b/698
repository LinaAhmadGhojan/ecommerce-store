"use client";

import { useActionState, useEffect, useState } from "react";
import { Plus, Search, UserPlus, X } from "lucide-react";
import { addCustomer } from "@/app/actions/baskets";
import { btn, FormMessage, inputCls, Label } from "@/components/ui/form";
import type { ActionResult } from "@/lib/baskets";
import { ItemFields } from "./ItemFields";

type Found = { id: number; name: string; phone: string | null };

/**
 * «إضافة زبونة»: بحث بالاسم أو الهاتف، أو زبونة جديدة بالاسم والهاتف،
 * ثم قطعها (صورة + سعر بالدرهم). لو الزبونة موجودة في السلة تُضاف القطع لطلبها.
 */
export function AddCustomerForm({ basketId }: { basketId: number }) {
  const [open, setOpen] = useState(false);
  const [rows, setRows] = useState([0]);
  const [picked, setPicked] = useState<Found | null>(null);
  const [isNew, setIsNew] = useState(false);
  const [q, setQ] = useState("");
  const [found, setFound] = useState<Found[]>([]);
  const [needCustomer, setNeedCustomer] = useState(false);

  // بعد نجاح الإضافة: تفريغ النموذج للزبونة التالية (React يفرّغ الحقول نفسها تلقائياً)
  const [state, action, pending] = useActionState(async (s: ActionResult, f: FormData) => {
    const r = await addCustomer(basketId, s, f);
    if (r?.ok) {
      setRows((x) => [Math.max(...x) + 1]); // معرّف جديد ← تُفرَّغ معاينة الصورة أيضاً
      setPicked(null);
      setIsNew(false);
      setQ("");
      setFound([]);
    }
    return r;
  }, undefined);

  // بحث مؤجل 300ms أثناء الكتابة
  useEffect(() => {
    if (picked || isNew || q.trim().length < 2) return;
    const t = setTimeout(async () => {
      const res = await fetch(`/api/customers/search?q=${encodeURIComponent(q.trim())}`);
      setFound(res.ok ? (await res.json()).data : []);
    }, 300);
    return () => clearTimeout(t);
  }, [q, picked, isNew]);

  if (!open) {
    return (
      <button type="button" onClick={() => setOpen(true)} className={`${btn.primary} w-full sm:w-auto`}>
        <UserPlus className="h-5 w-5" aria-hidden="true" />
        إضافة زبونة
      </button>
    );
  }

  return (
    <form
      action={action}
      // الزبونة لازم تكون مختارة قبل الإرسال — نمنعه هنا حتى لا تضيع القطع المكتوبة
      onSubmit={(e) => {
        if (!picked && !isNew) {
          e.preventDefault();
          setNeedCustomer(true);
          document.getElementById("customer-search")?.focus();
        }
      }}
      className="space-y-4 rounded-2xl border-2 border-brand-400 bg-surface p-4"
    >
      <div className="flex items-center justify-between">
        <h2 className="font-bold text-brand-800 dark:text-brand-100">إضافة زبونة</h2>
        <button type="button" onClick={() => setOpen(false)} className="rounded-lg p-2 hover:bg-brand-50 dark:hover:bg-white/5" aria-label="إغلاق">
          <X className="h-5 w-5" />
        </button>
      </div>
      <FormMessage state={state} />

      {/* 1. الزبونة */}
      {picked ? (
        <div className="flex items-center justify-between rounded-xl bg-brand-50 px-3 py-2 dark:bg-brand-900">
          <span>
            <b>{picked.name}</b> <span className="text-sm text-muted" dir="ltr">{picked.phone}</span>
          </span>
          <input type="hidden" name="customer_id" value={picked.id} />
          <button type="button" className="text-sm font-semibold text-brand-600" onClick={() => setPicked(null)}>
            تغيير
          </button>
        </div>
      ) : isNew ? (
        // key مختلف لكل فرع حتى لا يعيد React استخدام حقل البحث كحقل هاتف (فيبقى فيه الاسم)
        <div key="new-customer" className="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <Label htmlFor="new-name">اسم الزبونة</Label>
            <input id="new-name" name="name" required defaultValue={q} className={inputCls} />
          </div>
          <div>
            <Label htmlFor="new-phone">الهاتف</Label>
            <input id="new-phone" name="phone" required inputMode="tel" dir="ltr" placeholder="09…" className={`${inputCls} text-left`} />
          </div>
          <button type="button" className="text-start text-sm font-semibold text-brand-600" onClick={() => setIsNew(false)}>
            ← البحث عن زبونة موجودة
          </button>
        </div>
      ) : (
        <div key="search-customer">
          <Label htmlFor="customer-search">الزبونة</Label>
          <div className="relative">
            <Search className="pointer-events-none absolute start-3 top-1/2 h-5 w-5 -translate-y-1/2 text-muted" aria-hidden="true" />
            <input
              id="customer-search"
              value={q}
              onChange={(e) => {
                setQ(e.target.value);
                setNeedCustomer(false);
              }}
              aria-invalid={needCustomer}
              aria-describedby="customer-hint"
              placeholder="اكتبي الاسم أو رقم الهاتف"
              autoComplete="off"
              className={`${inputCls} ps-10`}
            />
          </div>
          <p id="customer-hint" className={`mt-1 text-sm ${needCustomer ? "font-semibold text-red-600" : "text-muted"}`}>
            {needCustomer
              ? "اختاري الزبونة أولاً: اضغطي على اسمها من القائمة، أو على «زبونة جديدة»."
              : "اكتبي حرفين على الأقل، ثم اضغطي على اسمها من القائمة."}
          </p>
          {q.trim().length >= 2 && (
            <ul className="mt-2 divide-y divide-border rounded-xl border border-border">
              {found.map((c) => (
                <li key={c.id}>
                  <button
                    type="button"
                    className="flex min-h-11 w-full items-center justify-between px-3 text-start hover:bg-brand-50 dark:hover:bg-white/5"
                    onClick={() => setPicked(c)}
                  >
                    <span className="font-semibold">{c.name}</span>
                    <span className="text-sm text-muted" dir="ltr">{c.phone}</span>
                  </button>
                </li>
              ))}
              <li>
                <button
                  type="button"
                  className="flex min-h-11 w-full items-center gap-2 px-3 text-start font-semibold text-brand-600 hover:bg-brand-50 dark:hover:bg-white/5"
                  onClick={() => setIsNew(true)}
                >
                  <UserPlus className="h-4 w-4" aria-hidden="true" />
                  زبونة جديدة «{q.trim()}»
                </button>
              </li>
            </ul>
          )}
        </div>
      )}

      {/* 2. القطع */}
      <fieldset className="space-y-3">
        <legend className="mb-1 text-sm font-semibold">القطع</legend>
        {rows.map((r, i) => (
          <div key={r} className="relative rounded-xl border border-border p-3">
            <ItemFields prefix={`items[${i}]`} index={r} />
            {rows.length > 1 && (
              <button
                type="button"
                onClick={() => setRows((x) => x.filter((v) => v !== r))}
                className="absolute end-2 top-2 rounded-lg p-1 text-muted hover:text-red-600"
                aria-label="حذف هذه القطعة"
              >
                <X className="h-4 w-4" />
              </button>
            )}
          </div>
        ))}
        <button type="button" onClick={() => setRows((x) => [...x, Math.max(...x) + 1])} className={btn.ghost}>
          <Plus className="h-4 w-4" aria-hidden="true" />
          قطعة أخرى
        </button>
      </fieldset>

      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <div>
          <Label htmlFor="agreed_total_syp">المبلغ الكلي ل.س (اختياري)</Label>
          <input id="agreed_total_syp" name="agreed_total_syp" inputMode="numeric" placeholder="مثلاً 122000 — بدل أسعار القطع" className={inputCls} />
        </div>
        <div>
          <Label htmlFor="pickup_location">مكان الاستلام (اختياري)</Label>
          <input id="pickup_location" name="pickup_location" placeholder="انخل، دمشق، مكتب وصلة…" className={inputCls} />
        </div>
      </div>
      <div>
        <Label htmlFor="note">ملاحظة (اختياري)</Label>
        <input id="note" name="note" className={inputCls} />
      </div>

      <button type="submit" disabled={pending} className={`${btn.primary} w-full`}>
        {pending ? "جارٍ الحفظ…" : "حفظ الزبونة وقطعها"}
      </button>
    </form>
  );
}
