"use client";

import { useActionState, useEffect, useState } from "react";
import { Check, ChevronDown, ImageOff, Plus, Search, UserPlus, X } from "lucide-react";
import { addCustomer } from "@/app/actions/baskets";
import { btn, FormMessage, inputCls, Label } from "@/components/ui/form";
import { CURRENCY_LABELS, CURRENCY_SHORT, type ActionResult, type BasketCustomer, type Currency } from "@/lib/baskets";
import { formatNumber, formatSyp } from "@/lib/format";
import { ItemFields } from "./ItemFields";

type Found = { id: number; name: string; phone: string | null };

/**
 * «إضافة زبونة»: بحث بالاسم أو الهاتف، أو زبونة جديدة بالاسم والهاتف،
 * ثم قطعها (صورة + سعر بالدرهم). لو الزبونة موجودة في السلة تُضاف القطع لطلبها.
 * بعد الحفظ تبقى الزبونة مختارة (لتكمّلي قطعاً أخرى لها)، وزر الإضافة يتحوّل لحالة «تمت الإضافة»
 * حتى لا يضيع الحفظ ولا تتكرر الإضافة بالغلط.
 */
export function AddCustomerForm({ basketId }: { basketId: number }) {
  const [open, setOpen] = useState(false);
  const [rows, setRows] = useState([0]);
  const [picked, setPicked] = useState<Found | null>(null);
  const [isNew, setIsNew] = useState(false);
  const [q, setQ] = useState("");
  const [found, setFound] = useState<Found[]>([]);
  const [needCustomer, setNeedCustomer] = useState(false);
  // آخر إضافة ناجحة (تبقى ظاهرة) + هل تغيّر شي بالنموذج بعدها (لإعادة تفعيل الزر)
  const [added, setAdded] = useState<{ name: string; pieces: number } | null>(null);
  const [dirty, setDirty] = useState(false);
  // طلب الزبونة كما انحفظ بالسلة (لمراجعته فوراً) + مفتوح/مطوي
  const [saved, setSaved] = useState<BasketCustomer | null>(null);
  const [showSaved, setShowSaved] = useState(true);
  // عملة الزبونة: ليرة افتراضياً، أو دولار/درهم (الأسعار والمبلغ بتتحوّل لليرة بسعر درهم السلة)
  const [currency, setCurrency] = useState<Currency>("SYP");

  // بعد نجاح الإضافة: تفريغ النموذج للزبونة التالية (React يفرّغ الحقول نفسها تلقائياً)
  const [state, action, pending] = useActionState(async (s: ActionResult, f: FormData) => {
    const r = await addCustomer(basketId, s, f);
    if (r?.ok) {
      const pieces = new Set([...f.keys()].map((k) => /^items\[(\d+)\]/.exec(k)?.[1]).filter(Boolean)).size;
      setRows((x) => [Math.max(...x) + 1]); // معرّف جديد ← تُفرَّغ معاينة الصورة أيضاً
      // نبقى على نفس الزبونة (بدل نموذج فارغ لزبونة جديدة)
      const who = r.customer ?? picked;
      setPicked(who ? { id: who.id, name: who.name, phone: who.phone } : null);
      setIsNew(false);
      setQ("");
      setFound([]);
      setAdded({ name: who?.name ?? "الزبونة", pieces });
      setSaved(r.saved ?? null);
      setShowSaved(true);
      setDirty(false);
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
      onChange={() => setDirty(true)}
      className="space-y-4 rounded-2xl border-2 border-brand-400 bg-surface p-4"
    >
      <div className="flex items-center justify-between">
        <h2 className="font-bold text-brand-800 dark:text-brand-100">إضافة زبونة</h2>
        <button type="button" onClick={() => setOpen(false)} className="rounded-lg p-2 hover:bg-brand-50 dark:hover:bg-white/5" aria-label="إغلاق">
          <X className="h-5 w-5" />
        </button>
      </div>
      <FormMessage state={state?.ok ? undefined : state} />
      {added && (
        <p role="status" className="flex items-center gap-2 rounded-xl bg-green-50 px-3 py-2 text-sm font-semibold text-green-800 dark:bg-green-950 dark:text-green-200">
          <Check className="h-4 w-4 shrink-0" aria-hidden="true" />
          انحفظت: {added.pieces} قطعة لـ {added.name}. بتقدري تكمّلي قطع لها، أو اضغطي «زبونة أخرى».
        </p>
      )}

      {saved && (
        <div className="rounded-xl border border-border bg-background">
          <button
            type="button"
            onClick={() => setShowSaved((v) => !v)}
            aria-expanded={showSaved}
            className="flex w-full items-center justify-between gap-3 px-3 py-2 text-start text-sm font-bold"
          >
            <span>
              اللي انحفظ عند {saved.customer.name}: {formatNumber(saved.pieces)} قطعة · {formatSyp(saved.due_syp)}
              {saved.in_currency && <span className="ms-1 text-muted">({saved.currency === "USD" ? "$" : "د.إ"} {formatNumber(saved.in_currency.due)})</span>}
            </span>
            <ChevronDown className={`h-4 w-4 shrink-0 transition ${showSaved ? "rotate-180" : ""}`} aria-hidden="true" />
          </button>
          {showSaved && (
            <div className="space-y-2 border-t border-border p-3">
              <ul className="grid grid-cols-3 gap-2 sm:grid-cols-4 lg:grid-cols-6">
                {saved.items.map((it) => (
                  <li key={it.id} className="overflow-hidden rounded-lg border border-border bg-surface text-xs">
                    <div className="aspect-square bg-background">
                      {it.image_url ? (
                        // eslint-disable-next-line @next/next/no-img-element
                        <img src={it.image_url} alt={it.product_name} className="h-full w-full object-cover" loading="lazy" />
                      ) : (
                        <span className="flex h-full items-center justify-center text-muted">
                          <ImageOff className="h-5 w-5" aria-hidden="true" />
                        </span>
                      )}
                    </div>
                    <p className="truncate px-1.5 pt-1 font-semibold">{it.product_name}</p>
                    <p className="px-1.5 pb-1 font-bold">
                      {saved.agreed_total_syp !== null ? "—" : it.price_syp !== null ? formatSyp(it.price_syp) : <span className="text-gold-600">بلا سعر</span>}
                      {it.quantity > 1 ? ` × ${it.quantity}` : ""}
                    </p>
                  </li>
                ))}
              </ul>
              <p className="text-sm text-muted">
                {saved.agreed_total_syp !== null && <>مبلغ كلي متفق عليه: <b>{formatSyp(saved.agreed_total_syp)}</b> · </>}
                {saved.pickup_location && <>📍 {saved.pickup_location} · </>}
                {saved.customer.phone ? <span dir="ltr">{saved.customer.phone}</span> : "بلا هاتف"}
              </p>
            </div>
          )}
        </div>
      )}

      {/* 1. الزبونة */}
      {picked ? (
        <div className="flex items-center justify-between rounded-xl bg-brand-50 px-3 py-2 dark:bg-brand-900">
          <span>
            <b>{picked.name}</b> <span className="text-sm text-muted" dir="ltr">{picked.phone}</span>
          </span>
          <input type="hidden" name="customer_id" value={picked.id} />
          <button
            type="button"
            className="text-sm font-semibold text-brand-600"
            onClick={() => {
              setPicked(null);
              setAdded(null);
              setSaved(null);
              setCurrency("SYP");
            }}
          >
            {added ? "زبونة أخرى" : "تغيير"}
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
            <Label htmlFor="new-phone">الهاتف (اختياري)</Label>
            <input id="new-phone" name="phone" inputMode="tel" dir="ltr" placeholder="09…" className={`${inputCls} text-left`} />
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

      {/* العملة: الزبونة الموجودة بالسلة بتحافظ على عملتها الأولى */}
      <div>
        <Label htmlFor="customer-currency">عملة الزبونة</Label>
        <select
          id="customer-currency"
          name="currency"
          value={currency}
          onChange={(e) => setCurrency(e.target.value as Currency)}
          className={inputCls}
        >
          {(Object.keys(CURRENCY_LABELS) as Currency[]).map((c) => (
            <option key={c} value={c}>
              {CURRENCY_LABELS[c]}{c === "SYP" ? " (الافتراضي)" : ""}
            </option>
          ))}
        </select>
        {currency !== "SYP" && (
          <p className="mt-1 text-sm text-muted">الأسعار والمبلغ الكلي بتكتبيهم بـ {CURRENCY_SHORT[currency]}، وبينحفظوا بالليرة بسعر درهم السلة.</p>
        )}
      </div>

      {/* 2. القطع */}
      <fieldset className="space-y-3">
        <legend className="mb-1 text-sm font-semibold">القطع</legend>
        {rows.map((r, i) => (
          <div key={r} className="relative rounded-xl border border-border p-3">
            <ItemFields prefix={`items[${i}]`} index={r} currency={currency} />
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
          <Label htmlFor="agreed_total_syp">المبلغ الكلي {CURRENCY_SHORT[currency]} (اختياري)</Label>
          <input
            id="agreed_total_syp"
            name="agreed_total_syp"
            inputMode={currency === "SYP" ? "numeric" : "decimal"}
            placeholder={currency === "SYP" ? "مثلاً 122000 — بدل أسعار القطع" : "بدل أسعار القطع"}
            className={inputCls}
          />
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

      {added && !dirty ? (
        // نفس القطع انحفظت للتو: نمنع الضغط المكرر لحد ما يتغيّر شي بالنموذج
        <button type="submit" disabled className={`${btn.primary} w-full opacity-70`}>
          <Check className="h-5 w-5" aria-hidden="true" />
          تمت الإضافة — {added.pieces} قطعة لـ {added.name}
        </button>
      ) : (
        <button type="submit" disabled={pending} className={`${btn.primary} w-full`}>
          {pending ? "جارٍ الحفظ…" : picked ? `إضافة القطع لـ ${picked.name}` : "حفظ الزبونة وقطعها"}
        </button>
      )}
    </form>
  );
}
