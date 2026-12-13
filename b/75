import type { ActionResult } from "@/lib/baskets";

/** أصناف موحّدة لحقول النماذج والأزرار — نفس الشكل في كل اللوحة */
export const inputCls =
  "block h-11 w-full rounded-xl border border-border bg-background px-3 text-base outline-none transition focus:border-brand-600 focus:ring-2 focus:ring-brand-200 aria-[invalid=true]:border-red-500";

export const btn = {
  primary:
    "inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-brand-600 px-4 font-bold text-white transition hover:bg-brand-800 disabled:opacity-60",
  gold: "inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-gold-400 px-4 font-bold text-brand-900 shadow-sm shadow-gold-400/40 transition hover:-translate-y-0.5 hover:bg-gold-600 disabled:opacity-60",
  ghost:
    "inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border border-border px-4 font-semibold transition hover:bg-brand-50 disabled:opacity-60 dark:hover:bg-white/5",
  danger:
    "inline-flex min-h-11 items-center justify-center gap-2 rounded-xl px-3 font-semibold text-red-700 transition hover:bg-red-50 disabled:opacity-60 dark:text-red-300 dark:hover:bg-red-950",
};

export function Label({ htmlFor, children }: { htmlFor: string; children: React.ReactNode }) {
  return (
    <label htmlFor={htmlFor} className="mb-1 block text-sm font-semibold">
      {children}
    </label>
  );
}

/** رسالة نجاح/خطأ بعد إجراء */
export function FormMessage({ state }: { state: ActionResult }) {
  if (!state?.message) return null;
  return (
    <p
      role={state.ok ? "status" : "alert"}
      className={`rounded-xl px-3 py-2 text-sm font-semibold ${
        state.ok
          ? "bg-brand-50 text-brand-800 dark:bg-brand-900 dark:text-brand-100"
          : "bg-red-50 text-red-700 dark:bg-red-950 dark:text-red-200"
      }`}
    >
      {state.message}
    </p>
  );
}
