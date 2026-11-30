import Link from "next/link";
import type { LucideIcon } from "lucide-react";

type Tone = "brand" | "gold" | "alert";

const TONES: Record<Tone, { accent: string; icon: string }> = {
  brand: { accent: "bg-brand-400", icon: "text-brand-600 bg-brand-100" },
  gold: { accent: "bg-gold-400", icon: "text-gold-600 bg-gold-100" },
  alert: { accent: "bg-red-500", icon: "text-red-700 bg-red-100" },
};

export function StatCard({
  label,
  value,
  hint,
  icon: Icon,
  tone = "brand",
  href,
}: {
  label: string;
  value: string;
  /** سطر صغير تحت الرقم: تفصيل أو شرح */
  hint?: string;
  icon: LucideIcon;
  tone?: Tone;
  /** لو موجود تصير البطاقة رابطاً للقائمة المفصّلة */
  href?: string;
}) {
  const t = TONES[tone];

  const body = (
    <>
      <span className={`absolute inset-x-0 top-0 h-1 ${t.accent}`} aria-hidden="true" />
      <div className="flex items-center justify-between gap-3">
        <div className="min-w-0">
          <p className="text-sm text-muted">{label}</p>
          {/* لا قصّ للأرقام: خط أصغر على الجوال، والرقم ينكسر لسطرين إن لزم بدل «245,...» */}
          <p className="mt-1 break-words text-lg font-extrabold leading-tight text-brand-800 sm:text-2xl dark:text-brand-100">{value}</p>
          {hint && <p className="mt-1 text-xs text-muted">{hint}</p>}
        </div>
        <span className={`hidden h-11 w-11 shrink-0 items-center justify-center rounded-xl sm:inline-flex ${t.icon}`}>
          <Icon className="h-5 w-5" aria-hidden="true" />
        </span>
      </div>
    </>
  );

  const cls = "relative block overflow-hidden rounded-2xl border border-border bg-surface p-4";

  return href ? (
    <Link href={href} className={`${cls} transition hover:border-brand-400 hover:shadow-sm`}>
      {body}
    </Link>
  ) : (
    <div className={cls}>{body}</div>
  );
}
