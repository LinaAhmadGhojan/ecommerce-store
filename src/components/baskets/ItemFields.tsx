"use client";

import { useState } from "react";
import { Camera } from "lucide-react";
import { inputCls } from "@/components/ui/form";
import { CURRENCY_SHORT, type Currency } from "@/lib/baskets";
import { compressInputFile } from "@/lib/compress-image";

/**
 * حقول قطعة واحدة: الصورة هي الأساس؛ السعر اختياري (أو مبلغ كلي للزبونة)، الكمية،
 * وتكلفة الشراء من شي إن بالدرهم (اختيارية — لحساب الطلبية والربح فقط).
 * prefix = "items[0]" للنموذج المتعدد، أو "" لقطعة مفردة.
 */
export function ItemFields({ prefix, index, currency = "SYP" }: { prefix: string; index: number; currency?: Currency }) {
  const [preview, setPreview] = useState<string | null>(null);
  const n = (f: string) => (prefix ? `${prefix}[${f}]` : f);
  const id = (f: string) => `item-${index}-${f}`;

  return (
    <div className="grid grid-cols-[5rem_1fr] gap-3">
      <label
        htmlFor={id("image")}
        className="relative flex h-20 w-20 cursor-pointer items-center justify-center overflow-hidden rounded-xl border-2 border-dashed border-border bg-background text-muted hover:border-brand-400"
      >
        {preview ? (
          // eslint-disable-next-line @next/next/no-img-element
          <img src={preview} alt="" className="h-full w-full object-cover" />
        ) : (
          <span className="flex flex-col items-center text-xs">
            <Camera className="h-6 w-6" aria-hidden="true" />
            صورة
          </span>
        )}
        <input
          id={id("image")}
          name={n("image")}
          type="file"
          accept="image/*"
          className="sr-only"
          aria-label="صورة القطعة"
          onChange={async (e) => {
            const input = e.currentTarget;
            const original = input.files?.[0];
            setPreview(original ? URL.createObjectURL(original) : null);
            // تصغير الصورة قبل الرفع (صور الجوال 4–8MB ← ~300KB)
            if (original) await compressInputFile(input);
          }}
        />
      </label>

      <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
        <div className="col-span-2 sm:col-span-1">
          <label htmlFor={id("price")} className="sr-only">السعر ({CURRENCY_SHORT[currency]}) (اختياري)</label>
          <input
            id={id("price")}
            name={n("price_syp")}
            inputMode={currency === "SYP" ? "numeric" : "decimal"}
            placeholder={`السعر ${CURRENCY_SHORT[currency]} (اختياري)`}
            className={inputCls}
          />
        </div>
        <div>
          <label htmlFor={id("qty")} className="sr-only">الكمية</label>
          <input id={id("qty")} name={n("quantity")} type="number" inputMode="numeric" min={1} defaultValue={1} placeholder="الكمية" className={inputCls} />
        </div>
        <div>
          <label htmlFor={id("cost")} className="sr-only">التكلفة بالدرهم (اختياري)</label>
          <input id={id("cost")} name={n("price_aed")} type="number" inputMode="decimal" step="0.01" min={0} placeholder="تكلفة شي إن د.إ" className={inputCls} />
        </div>
        <div className="col-span-2 sm:col-span-3">
          <label htmlFor={id("name")} className="sr-only">وصف (اختياري)</label>
          <input id={id("name")} name={n("product_name")} placeholder="وصف (اختياري)" className={inputCls} />
        </div>
      </div>
    </div>
  );
}
