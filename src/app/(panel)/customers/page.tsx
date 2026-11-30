import { RequirePermission } from "@/components/auth/RequirePermission";
import { ComingSoon } from "@/components/ui/ComingSoon";
import { PageHeader } from "@/components/ui/PageHeader";

export const metadata = { title: "الزبائن" };

export default function Page() {
  return (
    <RequirePermission permission="customers.manage">
      <PageHeader title="الزبائن" subtitle="ملف كل زبونة وكشف حسابها" />
      <ComingSoon phase="D6" />
    </RequirePermission>
  );
}
