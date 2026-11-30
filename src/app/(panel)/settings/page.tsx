import { RequirePermission } from "@/components/auth/RequirePermission";
import { ComingSoon } from "@/components/ui/ComingSoon";
import { PageHeader } from "@/components/ui/PageHeader";

export const metadata = { title: "الإعدادات" };

export default function Page() {
  return (
    <RequirePermission permission="settings.manage">
      <PageHeader title="الإعدادات" subtitle="سعر الصرف، شحن الكرتون، مراحل الشحن، المستخدمون" />
      <ComingSoon phase="D7" />
    </RequirePermission>
  );
}
