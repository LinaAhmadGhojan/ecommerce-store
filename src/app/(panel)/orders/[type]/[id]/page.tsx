import Link from "next/link";
import { notFound } from "next/navigation";
import { AlertTriangle, ArrowRight, ExternalLink, ImageOff, MapPin, Phone, ShoppingBasket } from "lucide-react";
import { DriverPicker, StatusActions } from "@/components/orders/OrderActions";
import { ApiError, mediaUrl } from "@/lib/api";
import { PAYMENT_METHODS } from "@/lib/baskets";
import { panelFetch } from "@/lib/dal";
import { formatRange, formatSyp, timeAgo } from "@/lib/format";
import { type OrderDetail } from "@/lib/orders";

export const metadata = { title: "تفاصيل الطلب" };

const TYPES = ["store", "links", "express"] as const;

export default async function OrderPage({ params }: PageProps<"/orders/[type]/[id]">) {
  const { type, id } = await params;
  if (!TYPES.includes(type as (typeof TYPES)[number]) || !/^\d+$/.test(id)) notFound();

  let d: OrderDetail;
  try {
    d = await panelFetch<OrderDetail>(`/v1/admin/orders/${type}/${id}`);
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) notFound();
    return <p role="alert" className="rounded-2xl bg-red-50 p-4 font-semibold text-red-700">{e instanceof ApiError ? e.message : "تعذّر تحميل الطلب."}</p>;
  }

  d.items.forEach((it) => (it.image_url = mediaUrl(it.image_url)));
  if (d.payment) d.payment.receipt_url = mediaUrl(d.payment.receipt_url);

  const drivers =
    d.type === "store"
      ? await panelFetch<{ data: { id: number; name: string; phone: string | null; active_orders: number }[] }>("/v1/admin/orders/drivers")
          .then((r) => r.data)
          .catch(() => [])
      : [];

  const o = d.order;
  const num = (k: string) => (typeof o[k] === "number" ? (o[k] as number) : null);
  const str = (k: string) => (typeof o[k] === "string" && o[k] ? (o[k] as string) : null);

  return (
    <>
      <Link href="/orders" className="mb-3 inline-flex items-center gap-1 text-sm font-semibold text-brand-600">
        <ArrowRight className="h-4 w-4" aria-hidden="true" />
        كل الطلبات
      </Link>

      <header className="mb-5 flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-2xl font-extrabold text-brand-800 dark:text-brand-100">
            طلب <span dir="ltr">{o.reference}</span>
          </h1>
          <p className="text-sm text-muted">
            {d.type === "store" ? "متجر وصلة" : d.type === "links" ? "رابط / شي إن" : "إكسبرس"} · {timeAgo(o.created_at)}
          </p>
        </div>
        <span className={`inline-flex items-center gap-1 rounded-full px-3 py-1 text-sm font-bold ${o.is_late ? "bg-red-100 text-red-700" : "bg-gold-100 text-gold-600"}`}>
          {o.is_late && <AlertTriangle className="h-4 w-4" aria-hidden="true" />}
          {o.status_label}
          {o.is_late && " · متأخر"}
        </span>
      </header>

      <div className="grid grid-cols-1 gap-6 xl:grid-cols-3">
        <div className="space-y-6 xl:col-span-2">
          {/* الإجراء التالي — أهم شيء في الصفحة */}
          {(d.type === "store" || d.type === "express") && (
            <section aria-labelledby="next-title" className="rounded-2xl border-2 border-brand-400 bg-surface p-4">
              <h2 id="next-title" className="mb-3 font-bold text-brand-800 dark:text-brand-100">الخطوة التالية</h2>
              <StatusActions d={d} />
            </section>
          )}
          {d.type === "links" && d.basket && (
            <section className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border-2 border-brand-400 bg-surface p-4">
              <p className="flex items-center gap-2">
                <ShoppingBasket className="h-5 w-5 text-brand-600" aria-hidden="true" />
                ضمن <b>{d.basket.title}</b> · {d.basket.status_label}
                {d.basket.eta_from && <> · التسليم {formatRange(d.basket.eta_from, d.basket.eta_to)}</>}
              </p>
              <Link href={`/baskets/${d.basket.id}`} className="rounded-xl bg-brand-600 px-4 py-2 font-bold text-white">
                فتح السلة
              </Link>
            </section>
          )}

          {/* القطع — للإكسبرس: «الأغراض» وتختفي إن كان الطلب طرداً بلا أغراض */}
          {(d.type !== "express" || d.items.length > 0) && (
          <section aria-labelledby="items-title" className="rounded-2xl border border-border bg-surface p-4">
            <h2 id="items-title" className="mb-3 font-bold text-brand-800 dark:text-brand-100">
              {d.type === "express" ? "الأغراض المطلوبة" : "القطع"} ({d.items.length})
            </h2>
            {d.items.length === 0 ? (
              <p className="text-sm text-muted">لا قطع مسجّلة.</p>
            ) : (
              <ul className="divide-y divide-border">
                {d.items.map((it, i) => (
                  <li key={i} className="flex items-center gap-3 py-3">
                    <span className="flex h-14 w-14 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-background text-muted">
                      {it.image_url ? (
                        // eslint-disable-next-line @next/next/no-img-element
                        <img src={it.image_url} alt={it.name} className="h-full w-full object-cover" loading="lazy" />
                      ) : (
                        <ImageOff className="h-5 w-5" aria-hidden="true" />
                      )}
                    </span>
                    <div className="min-w-0 flex-1">
                      <p className="truncate font-semibold">{it.name}</p>
                      <p className="text-sm text-muted">
                        {[it.quantity !== null ? `× ${it.quantity}` : null, it.variant].filter(Boolean).join(" · ")}
                      </p>
                    </div>
                    {it.line_syp !== null && <b>{formatSyp(it.line_syp)}</b>}
                  </li>
                ))}
              </ul>
            )}
          </section>
          )}

          {/* الخط الزمني (متجر) */}
          {d.timeline && d.timeline.length > 0 && (
            <section aria-labelledby="timeline-title" className="rounded-2xl border border-border bg-surface p-4">
              <h2 id="timeline-title" className="mb-3 font-bold text-brand-800 dark:text-brand-100">ما حدث</h2>
              <ol className="space-y-3 border-s-2 border-border ps-4">
                {d.timeline.map((e, i) => (
                  <li key={i} className="relative">
                    <span className="absolute -start-[1.4rem] top-1.5 h-2.5 w-2.5 rounded-full bg-brand-400" aria-hidden="true" />
                    <p className="font-semibold">
                      {e.title}
                      {e.internal && <span className="ms-2 rounded bg-background px-1.5 text-xs text-muted">داخلي</span>}
                    </p>
                    <p className="text-xs text-muted">
                      {timeAgo(e.at)}
                      {e.by ? ` · ${e.by}` : ""}
                      {e.note ? ` · ${e.note}` : ""}
                    </p>
                  </li>
                ))}
              </ol>
            </section>
          )}
        </div>

        <aside className="space-y-4">
          {/* الزبونة */}
          {d.customer && (
            <section className="rounded-2xl border border-border bg-surface p-4">
              <h2 className="mb-2 font-bold text-brand-800 dark:text-brand-100">الزبونة</h2>
              <p className="font-semibold">{d.customer.name}</p>
              {d.customer.phone && (
                <a href={`tel:${d.customer.phone}`} className="mt-1 inline-flex items-center gap-2 text-brand-600" dir="ltr">
                  <Phone className="h-4 w-4" aria-hidden="true" /> {d.customer.phone}
                </a>
              )}
              {d.customer.phone && (
                <a
                  href={`https://wa.me/${d.customer.phone.replace(/^0/, "963")}`}
                  target="_blank"
                  rel="noopener noreferrer"
                  className="mt-2 flex items-center gap-1 text-sm font-semibold text-brand-600"
                >
                  <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" /> فتح واتساب
                </a>
              )}
              {o.customer_notes && <p className="mt-2 rounded-lg bg-background p-2 text-sm">«{o.customer_notes}»</p>}
            </section>
          )}

          {/* المبلغ */}
          <section className="rounded-2xl border border-border bg-surface p-4">
            <h2 className="mb-2 font-bold text-brand-800 dark:text-brand-100">المبلغ</h2>
            {d.quote && d.quote.lines.length > 0 && (
              <dl className="mb-2 grid grid-cols-[1fr_auto] gap-x-3 gap-y-1 text-sm">
                {d.quote.lines.map((l, i) => (
                  <div key={i} className="contents">
                    <dt className="text-muted">{l.label}</dt>
                    <dd className="text-end">{formatSyp(l.amount_syp)}</dd>
                  </div>
                ))}
              </dl>
            )}
            {d.type === "express" && num("total_syp") === null && <p className="text-sm text-muted">لم يُحسب سعر لهذا الطلب بعد.</p>}
            <dl className="grid grid-cols-2 gap-y-1 text-sm">
              {num("subtotal_syp") !== null && (<><dt className="text-muted">القطع</dt><dd className="text-end">{formatSyp(num("subtotal_syp")!)}</dd></>)}
              {num("shipping_syp") ? (<><dt className="text-muted">التوصيل</dt><dd className="text-end">{formatSyp(num("shipping_syp")!)}</dd></>) : null}
              {num("discount_syp") ? (<><dt className="text-muted">خصم</dt><dd className="text-end">−{formatSyp(num("discount_syp")!)}</dd></>) : null}
              {num("total_syp") !== null && (<><dt className="font-bold">الإجمالي</dt><dd className="text-end font-bold">{formatSyp(num("total_syp")!)}</dd></>)}
              {num("paid_syp") !== null && (<><dt className="text-muted">المدفوع</dt><dd className="text-end">{formatSyp(num("paid_syp")!)}</dd></>)}
              {num("balance_syp") !== null && (<><dt className="font-bold text-gold-600">الباقي</dt><dd className="text-end font-bold text-gold-600">{formatSyp(num("balance_syp")!)}</dd></>)}
            </dl>
            {d.quote?.note && <p className="mt-2 text-xs text-muted">{d.quote.note}</p>}
            {d.payment && (
              <p className="mt-2 text-sm text-muted">
                الدفع: {PAYMENT_METHODS[d.payment.method] ?? d.payment.method} · {d.payment.status === "paid" ? "مدفوع ✓" : "بانتظار الدفع"}
                {d.payment.receipt_url && (
                  <a href={d.payment.receipt_url} target="_blank" rel="noopener noreferrer" className="ms-2 font-semibold text-brand-600">
                    الإيصال
                  </a>
                )}
              </p>
            )}
          </section>

          {/* التوصيل (متجر) */}
          {d.type === "store" && (
            <section className="space-y-3 rounded-2xl border border-border bg-surface p-4">
              <h2 className="font-bold text-brand-800 dark:text-brand-100">التوصيل</h2>
              {d.address && (
                <p className="flex gap-2 text-sm">
                  <MapPin className="mt-0.5 h-4 w-4 shrink-0 text-brand-600" aria-hidden="true" />
                  {Object.values(d.address).join("، ")}
                </p>
              )}
              {str("tracking_number") && <p className="text-sm">رقم التتبع: <b dir="ltr">{str("tracking_number")}</b></p>}
              {str("eta_label") && <p className="text-sm">المدة المتوقعة: {str("eta_label")}</p>}
              {str("failure_reason") && <p className="rounded-lg bg-red-50 p-2 text-sm font-semibold text-red-700">تعذّر التسليم: {str("failure_reason")}</p>}
              <DriverPicker orderId={o.id} current={d.driver ?? null} drivers={drivers} />
            </section>
          )}

          {/* تفاصيل الإكسبرس */}
          {d.type === "express" && (
            <section className="rounded-2xl border border-border bg-surface p-4 text-sm">
              <h2 className="mb-2 font-bold text-brand-800 dark:text-brand-100">تفاصيل المشوار</h2>
              <dl className="space-y-1">
                {[
                  ["الخدمة", str("service_type")],
                  ["النوع", str("category")],
                  ["المتجر", str("store_name")],
                  ["من", str("origin")],
                  ["إلى", str("destination")],
                  ["العنوان", str("delivery_address")],
                  ["هاتف التواصل", str("contact_phone")],
                  ["الطرد", str("parcel")],
                  ["الاستعجال", str("urgency")],
                  ["الشحن", str("carrier")],
                ]
                  .filter(([, v]) => v)
                  .map(([k, v]) => (
                    <div key={k} className="flex justify-between gap-2">
                      <dt className="text-muted">{k}</dt>
                      <dd className="text-end">{v}</dd>
                    </div>
                  ))}
              </dl>
            </section>
          )}

          {/* دفعات الرابط */}
          {d.payments && d.payments.length > 0 && (
            <section className="rounded-2xl border border-border bg-surface p-4">
              <h2 className="mb-2 font-bold text-brand-800 dark:text-brand-100">الدفعات</h2>
              <ul className="space-y-1 text-sm">
                {d.payments.map((p, i) => (
                  <li key={i} className="flex justify-between rounded-lg bg-background px-3 py-2">
                    <span>
                      {PAYMENT_METHODS[p.method] ?? p.method}
                      {p.status !== "confirmed" && <span className="ms-1 text-gold-600">(بانتظار التأكيد)</span>}
                    </span>
                    <b>{formatSyp(p.amount_syp)}</b>
                  </li>
                ))}
              </ul>
            </section>
          )}
        </aside>
      </div>
    </>
  );
}
