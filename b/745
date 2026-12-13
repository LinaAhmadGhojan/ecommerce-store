import { RequirePermission } from "@/components/auth/RequirePermission";
import { ComingSoon } from "@/components/ui/ComingSoon";
import { PageHeader } from "@/components/ui/PageHeader";

export const metadata = { title: "التوصيل" };

export default function Page() {
  return (
    <RequirePermission permission="delivery.manage">
      <PageHeader title="التوصيل" subtitle="المناديب ومهام التوصيل" />
      <ComingSoon phase="D5" />
    </RequirePermission>
  );
}
