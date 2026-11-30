import { Shell } from "@/components/shell/Shell";
import { requireUser } from "@/lib/dal";

/**
 * كل صفحات اللوحة داخل هذه المجموعة: تتحقق من الجلسة عند Laravel،
 * وتأخذ القائمة الجانبية (مفلترة حسب صلاحيات المستخدم) والشريط العلوي.
 */
export default async function PanelLayout({ children }: { children: React.ReactNode }) {
  const user = await requireUser();

  return (
    <Shell user={{ name: user.name, roleLabel: user.role_label ?? user.role, permissions: user.permissions }}>
      {children}
    </Shell>
  );
}
