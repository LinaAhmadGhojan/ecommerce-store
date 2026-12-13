export function PageHeader({ title, subtitle, actions }: { title: string; subtitle?: string; actions?: React.ReactNode }) {
  return (
    <div className="mb-6 flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 className="text-2xl font-extrabold text-brand-800 dark:text-brand-100">{title}</h1>
        <div className="mt-2 h-1 w-12 wasla-underline rounded-full bg-gold-400" />
        {subtitle && <p className="mt-2 text-sm text-muted">{subtitle}</p>}
      </div>
      {actions}
    </div>
  );
}
