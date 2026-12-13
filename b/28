import Link from "next/link";
import { Coins, History, Package, Truck, Users } from "lucide-react";
import { GeneralForm, RateForm, StageRow, type Stage } from "@/components/settings/SettingsForms";
import { StaffManager, type RoleInfo, type StaffRow } from "@/components/settings/StaffManager";
import { PageHeader } from "@/components/ui/PageHeader";
import { ApiError } from "@/lib/api";
import { panelFetch, requireUser } from "@/lib/dal";
import { formatDay, formatNumber, timeAgo } from "@/lib/format";

export const metadata = { title: "الإعدادات" };

type Settings = {
  exchange_rate: { rate: number; set_at: string | null; set_by: string | null; history: { rate: number; note: string | null; at: string | null }[] };
  carton_fee_aed: number;
  deposit_percent: number;
  stages: Stage[];
};

export default async function SettingsPage() {
  const user = await requireUser();
  const canSettings = user.permissions.includes("settings.manage");
  const canStaff = user.permissions.includes("staff.manage");

  if (!canSettings && !canStaff) {
    return <p className="rounded-2xl bg-surface p-6 text-center font-bold">لا تملكين صلاحية هذه الصفحة</p>;
  }

  let settings: Settings | null = null;
  let staff: { data: StaffRow[]; roles: RoleInfo[] } | null = null;
  try {
    [settings, staff] = await Promise.all([
      canSettings ? panelFetch<Settings>("/v1/admin/settings") : Promise.resolve(null),
      canStaff ? panelFetch<{ data: StaffRow[]; roles: RoleInfo[] }>("/v1/admin/staff") : Promise.resolve(null),
    ]);
  } catch (e) {
    return <p role="alert" className="rounded-2xl bg-red-50 p-4 font-semibold text-red-700">{e instanceof ApiError ? e.message : "تعذّر تحميل الإعدادات."}</p>;
  }

  return (
    <>
      <PageHeader title="الإعدادات" subtitle="الأسعار والسلال ومراحل الشحن والموظفون" />

      <div className="grid grid-cols-1 gap-6 xl:grid-cols-2">
        {settings && (
          <>
            <Card icon={Coins} title="سعر الصرف">
              <p className="mb-3 text-sm">
                الحالي: <b className="text-lg">{formatNumber(settings.exchange_rate.rate)}</b> ل.س لكل درهم
                {settings.exchange_rate.set_at && (
                  <span className="text-muted"> · حُدِّث {timeAgo(settings.exchange_rate.set_at)}{settings.exchange_rate.set_by ? ` · ${settings.exchange_rate.set_by}` : ""}</span>
                )}
              </p>
              <RateForm rate={settings.exchange_rate.rate} />
              {settings.exchange_rate.history.length > 1 && (
                <details className="mt-3 text-sm">
                  <summary className="cursor-pointer font-semibold text-brand-600">آخر التغييرات</summary>
                  <ul className="mt-2 space-y-1 text-muted">
                    {settings.exchange_rate.history.map((h, i) => (
                      <li key={i}>{formatDay(h.at)}: <b className="text-foreground">{formatNumber(h.rate)}</b>{h.note ? ` — ${h.note}` : ""}</li>
                    ))}
                  </ul>
                </details>
              )}
            </Card>

            <Card icon={Package} title="السلال">
              <GeneralForm cartonFee={settings.carton_fee_aed} deposit={settings.deposit_percent} />
            </Card>

            <Card icon={Truck} title="مراحل الشحن والرسائل" wide>
              <p className="mb-2 text-sm text-muted">عند كل تحديث مرحلة في السلة تصل الرسالة لكل زبائنها، والموعد المتوقع = مجموع الأيام المتبقية.</p>
              <ol className="divide-y divide-border">
                {settings.stages.map((s, i) => (
                  <StageRow key={s.id} stage={s} index={i} />
                ))}
              </ol>
            </Card>
          </>
        )}

        {staff && (
          <Card icon={Users} title="الموظفون والصلاحيات" wide>
            <StaffManager staff={staff.data} roles={staff.roles} meId={user.id} />
            <Link href="/settings/audit" className="mt-4 inline-flex items-center gap-2 rounded-xl border border-border px-4 py-2 text-sm font-semibold text-brand-600 hover:bg-brand-50 dark:hover:bg-white/5">
              <History className="h-4 w-4" aria-hidden="true" /> سجل النشاط: من فعل ماذا ومتى
            </Link>
          </Card>
        )}
      </div>
    </>
  );
}

function Card({ icon: Icon, title, wide, children }: { icon: typeof Coins; title: string; wide?: boolean; children: React.ReactNode }) {
  return (
    <section className={`rounded-2xl border border-border bg-surface p-4 ${wide ? "xl:col-span-2" : ""}`}>
      <h2 className="mb-3 flex items-center gap-2 font-bold text-brand-800 dark:text-brand-100">
        <Icon className="h-5 w-5 text-brand-600" aria-hidden="true" /> {title}
      </h2>
      {children}
    </section>
  );
}
