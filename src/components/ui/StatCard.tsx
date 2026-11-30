import type { LucideIcon } from "lucide-react";

export function StatCard({
  label,
  value,
  icon: Icon,
  tone = "brand",
}: {
  label: string;
  value: string;
  icon: LucideIcon;
  tone?: "brand" | "gold";
}) {
  const accent = tone === "gold" ? "bg-gold-400" : "bg-brand-400";
  const iconColor = tone === "gold" ? "text-gold-600 bg-gold-100" : "text-brand-600 bg-brand-100";

  return (
    <div className="relative overflow-hidden rounded-2xl border border-border bg-surface p-4">
      <span className={`absolute inset-x-0 top-0 h-1 ${accent}`} aria-hidden="true" />
      <div className="flex items-center justify-between gap-3">
        <div>
          <p className="text-sm text-muted">{label}</p>
          <p className="mt-1 text-2xl font-extrabold text-brand-800 dark:text-brand-100">{value}</p>
        </div>
        <span className={`inline-flex h-11 w-11 items-center justify-center rounded-xl ${iconColor}`}>
          <Icon className="h-5 w-5" aria-hidden="true" />
        </span>
      </div>
    </div>
  );
}
