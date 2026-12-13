import { Lock } from "lucide-react";
import { requireUser, type Permission } from "@/lib/dal";

/**
 * يحمي محتوى الصفحة: بدون الصلاحية تظهر رسالة بدل المحتوى.
 * (إخفاء الرابط من القائمة وحده لا يكفي — يمكن كتابة العنوان يدوياً.)
 * Laravel يرفض أيضاً أي طلب بيانات بلا صلاحية، فهذه طبقة واجهة فوق الحماية الحقيقية.
 */
export async function RequirePermission({ permission, children }: { permission: Permission; children: React.ReactNode }) {
  const user = await requireUser();

  if (!user.permissions.includes(permission)) {
    return (
      <div className="flex flex-col items-center justify-center rounded-2xl border border-border bg-surface px-6 py-16 text-center">
        <span className="inline-flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-100 text-brand-600">
          <Lock className="h-7 w-7" aria-hidden="true" />
        </span>
        <p className="mt-4 text-lg font-bold">لا تملكين صلاحية هذه الصفحة</p>
        <p className="mt-1 text-sm text-muted">اطلبي من المديرة إضافة الصلاحية لحسابك.</p>
      </div>
    );
  }

  return <>{children}</>;
}
