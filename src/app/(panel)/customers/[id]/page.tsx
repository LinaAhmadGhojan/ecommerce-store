import Link from "next/link";
import { notFound } from "next/navigation";
import { ArrowRight, Banknote, ExternalLink, Phone, Receipt, Wallet } from "lucide-react";
import { RequirePermission } from "@/components/auth/RequirePermission";
import { EditCustomer } from "@/components/customers/EditCustomer";
import { CustomerMarketer } from "@/components/marketers/MarketerForms";
import { StatCard } from "@/components/ui/StatCard";
import { ApiError } from "@/lib/api";
import { panelFetch, requireUser } from "@/lib/dal";
import { formatDay, formatSyp } from "@/lib/format";

export const metadata = { title: "كشف حساب زبونة" };

type Statement = {
  customer: { id: number; name: string; phone: string | null; email: string | null; is_guest: boolean; joined_at: string | null; marketer: { id: number; name: string; code: string } | null };
  summary: { due_syp: number; paid_syp: number; balance_syp: number; credit_syp: number; store_credit_syp: number };
  entries: {
    date: string | null;
    kind: "debit" | "credit";
    type: "links" | "store";
    order_id: number;
    label: string;
    amount_syp: number;
    status_label: string;
    balance_syp: number;
  }[];
};

export default async function CustomerPage({ params }: PageProps<"/customers/[id]">) {
  const { id } = await params;
  if (!/^\d+$/.test(id)) notFound();

  return (
    <RequirePermission permission="customers.manage">
      <View id={id} />
    </RequirePermission>
  );
}

async function View({ id }: { id: string }) {
  let d: Statement;
  try {
    d = await panelFetch<Statement>(`/v1/admin/customers/${id}`);
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) notFound();
    return <p role="alert" className="rounded-2xl bg-red-50 p-4 font-semibold text-red-700">{e instanceof ApiError ? e.message : "تعذّر تحميل الزبونة."}</p>;
  }

  const c = d.customer;
  const s = d.summary;
  const [user, marketers] = await Promise.all([
    requireUser(),
    panelFetch<{ data: { id: number; name: string; code: string }[] }>("/v1/admin/marketer-options").then((r) => r.data).catch(() => []),
  ]);

  return (
    <>
      <Link href="/customers" className="mb-3 inline-flex items-center gap-1 text-sm font-semibold text-brand-600">
        <ArrowRight className="h-4 w-4" aria-hidden="true" /> كل الزبائن
      </Link>

      <header className="mb-5 flex flex-wrap items-start justify-between gap-3">
        <div className="space-y-1">
          <h1 className="text-2xl font-extrabold text-brand-800 dark:text-brand-100">{c.name}</h1>
          <p className="flex flex-wrap items-center gap-3 text-sm">
            {c.phone && (
              <a href={`tel:${c.phone}`} className="inline-flex items-center gap-1 text-brand-600" dir="ltr">
                <Phone className="h-4 w-4" aria-hidden="true" /> {c.phone}
              </a>
            )}
            {c.phone && (
              <a href={`https://wa.me/${c.phone.replace(/^0/, "963")}`} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1 font-semibold text-brand-600">
                <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" /> واتساب
              </a>
            )}
            {c.is_guest && <span className="rounded-full bg-background px-2 py-0.5 text-xs text-muted">أُضيفت من السلة — بلا حساب على الموقع</span>}
          </p>
          {c.joined_at && <p className="text-xs text-muted">زبونة منذ {formatDay(c.joined_at)}</p>}
        </div>
        <EditCustomer id={c.id} name={c.name} phone={c.phone} />
      </header>

      {(marketers.length > 0 || c.marketer) && (
        <section className="mb-6 max-w-xl rounded-2xl border border-border bg-surface p-4">
          <CustomerMarketer customerId={c.id} current={c.marketer} options={marketers} canChange={user.role === "admin"} />
        </section>
      )}

      <section aria-label="ملخص الحساب" className="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatCard label="مجموع طلباتها" value={formatSyp(s.due_syp)} icon={Receipt} />
        <StatCard label="دفعت" value={formatSyp(s.paid_syp)} icon={Wallet} />
        <StatCard label="الباقي عليها" value={formatSyp(s.balance_syp)} icon={Banknote} tone={s.balance_syp > 0 ? "gold" : "brand"} />
        <StatCard
          label="لها عندنا"
          value={formatSyp(s.credit_syp + s.store_credit_syp)}
          hint={s.store_credit_syp ? `منها رصيد متجر ${formatSyp(s.store_credit_syp)}` : "دفعات زائدة أو رصيد"}
          icon={Wallet}
        />
      </section>

      <section aria-labelledby="statement-title" className="rounded-2xl border border-border bg-surface">
        <h2 id="statement-title" className="border-b border-border px-4 py-3 font-bold text-brand-800 dark:text-brand-100">كشف الحساب</h2>
        {d.entries.length === 0 ? (
          <p className="p-6 text-center text-muted">لا حركات بعد.</p>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full min-w-[36rem] text-sm">
              <thead className="bg-background text-muted">
                <tr>
                  <th scope="col" className="px-4 py-2 text-start font-semibold">التاريخ</th>
                  <th scope="col" className="px-4 py-2 text-start font-semibold">الحركة</th>
                  <th scope="col" className="px-4 py-2 text-end font-semibold">عليها</th>
                  <th scope="col" className="px-4 py-2 text-end font-semibold">دفعت</th>
                  <th scope="col" className="px-4 py-2 text-end font-semibold">الرصيد</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {d.entries.map((e, i) => (
                  <tr key={i}>
                    <td className="whitespace-nowrap px-4 py-2 text-muted">{formatDay(e.date)}</td>
                    <td className="px-4 py-2">
                      <Link href={`/orders/${e.type}/${e.order_id}`} className="font-semibold hover:text-brand-600">{e.label}</Link>
                      <span className="block text-xs text-muted">{e.status_label}</span>
                    </td>
                    <td className="px-4 py-2 text-end">{e.kind === "debit" ? formatSyp(e.amount_syp) : ""}</td>
                    <td className="px-4 py-2 text-end text-brand-600">{e.kind === "credit" ? formatSyp(e.amount_syp) : ""}</td>
                    <td className={`px-4 py-2 text-end font-bold ${e.balance_syp > 0 ? "text-gold-600" : ""}`}>{formatSyp(e.balance_syp)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>
    </>
  );
}
