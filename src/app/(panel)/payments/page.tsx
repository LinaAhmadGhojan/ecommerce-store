import { RequirePermission } from "@/components/auth/RequirePermission";
import { ComingSoon } from "@/components/ui/ComingSoon";
import { PageHeader } from "@/components/ui/PageHeader";

export const metadata = { title: "المدفوعات" };

export default function Page() {
  return (
    <RequirePermission permission="payments.manage">
      <PageHeader title="المدفوعات" subtitle="تأكيد الدفعات والعرابين" />
      <ComingSoon phase="D6" />
    </RequirePermission>
  );
}
