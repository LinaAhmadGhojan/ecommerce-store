import { ComingSoon } from "@/components/ui/ComingSoon";
import { PageHeader } from "@/components/ui/PageHeader";

export const metadata = { title: "السلال" };

export default function Page() {
  return (
    <>
      <PageHeader title="السلال" subtitle="فتح السلال وإضافة الزبائن والقطع وتسكيرها" />
      <ComingSoon phase="D4" />
    </>
  );
}
