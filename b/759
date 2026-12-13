import { RequirePermission } from "@/components/auth/RequirePermission";
import { ComingSoon } from "@/components/ui/ComingSoon";
import { PageHeader } from "@/components/ui/PageHeader";

export const metadata = { title: "السلال" };

export default function Page() {
  return (
    <RequirePermission permission="baskets.manage">
      <PageHeader title="السلال" subtitle="فتح السلال وإضافة الزبائن والقطع وتسكيرها" />
      <ComingSoon phase="D4" />
    </RequirePermission>
  );
}
