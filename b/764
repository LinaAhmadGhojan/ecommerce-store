import { RequirePermission } from "@/components/auth/RequirePermission";
import { Banknote, Clock, PackageSearch, ShoppingBasket } from "lucide-react";
import { PageHeader } from "@/components/ui/PageHeader";
import { StatCard } from "@/components/ui/StatCard";

export const metadata = { title: "الرئيسية" };

/**
 * الرئيسية (D3). الأرقام ثابتة مؤقتاً «—» حتى يجهز GET /api/v1/admin/overview في المرحلة D3.1.
 */
export default function DashboardPage() {
  return (
    <RequirePermission permission="dashboard.view">
      <PageHeader title="الرئيسية" subtitle="نظرة سريعة على يوم وصلة" />

      <section aria-label="أرقام اليوم" className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard label="طلبات اليوم" value="—" icon={PackageSearch} />
        <StatCard label="سلال مفتوحة" value="—" icon={ShoppingBasket} />
        <StatCard label="باقٍ على الزبائن (ل.س)" value="—" icon={Banknote} tone="gold" />
        <StatCard label="طلبات متأخرة" value="—" icon={Clock} />
      </section>

      <section className="mt-6 rounded-2xl border border-border bg-surface p-5">
        <h2 className="text-lg font-bold text-brand-800 dark:text-brand-100">المطلوب منك الآن</h2>
        <p className="mt-2 text-sm text-muted">ستظهر هنا الاستثناءات: دفعات تنتظر التأكيد، طلبات متأخرة، سلال قاربت موعد إغلاقها.</p>
      </section>
    </RequirePermission>
  );
}
