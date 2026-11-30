import { Hammer } from "lucide-react";

/** صفحة لم تُبنَ بعد — تذكر مرحلتها في خطة البناء. */
export function ComingSoon({ phase }: { phase: string }) {
  return (
    <div className="flex flex-col items-center justify-center rounded-2xl border border-dashed border-border bg-surface px-6 py-16 text-center">
      <span className="inline-flex h-14 w-14 items-center justify-center rounded-2xl bg-gold-100 text-gold-600">
        <Hammer className="h-7 w-7" aria-hidden="true" />
      </span>
      <p className="mt-4 text-lg font-bold text-brand-800 dark:text-brand-100">قيد البناء</p>
      <p className="mt-1 text-sm text-muted">هذه الشاشة ضمن المرحلة {phase} من خطة بناء لوحة الإدارة.</p>
    </div>
  );
}
