import { RequirePermission } from "@/components/auth/RequirePermission";
import { ComingSoon } from "@/components/ui/ComingSoon";
import { PageHeader } from "@/components/ui/PageHeader";

export const metadata = { title: "الطلبات" };

export default function Page() {
  return (
    <RequirePermission permission="orders.manage">
      <PageHeader title="الطلبات" subtitle="كل الطلبات وحالاتها" />
      <ComingSoon phase="D5" />
    </RequirePermission>
  );
}
