import { NextResponse, type NextRequest } from "next/server";
import { getSessionToken } from "@/lib/session";

/**
 * تنزيل ملفات السلة (ورقة الفرز / الليبلات) — Next يجيب الـ PDF من Laravel بتوكن الجلسة
 * ويمرّره للمتصفح كما هو. التوكن لا يخرج من الخادم.
 */
export async function GET(req: NextRequest, ctx: RouteContext<"/api/baskets/[id]/export/[kind]">) {
  const { id, kind } = await ctx.params;
  if (!/^\d+$/.test(id) || !["sheet", "labels", "receipts", "parcels"].includes(kind)) {
    return NextResponse.json({ message: "رابط غير صحيح." }, { status: 404 });
  }

  const token = await getSessionToken();
  const base = process.env.WASLA_API_URL;
  if (!token || !base) return NextResponse.redirect(new URL("/login", req.url));

  const customer = req.nextUrl.searchParams.get("customer");
  const params = new URLSearchParams();
  if (customer && /^\d+$/.test(customer)) params.set("customer", customer);
  if (req.nextUrl.searchParams.get("color") === "1") params.set("color", "1");
  const qs = params.size ? `?${params}` : "";

  let res: Response;
  try {
    res = await fetch(`${base.replace(/\/$/, "")}/v1/admin/baskets/${id}/export/${kind}${qs}`, {
      headers: { Accept: "application/pdf, application/json", Authorization: `Bearer ${token}` },
      cache: "no-store",
    });
  } catch {
    return new NextResponse("تعذّر الاتصال بخادم وصلة.", { status: 503, headers: { "Content-Type": "text/plain; charset=utf-8" } });
  }

  if (!res.ok || !res.headers.get("content-type")?.includes("pdf")) {
    const data = await res.json().catch(() => null);
    const message = (data && typeof data.message === "string" && data.message) || "تعذّر تجهيز الملف.";
    return new NextResponse(message, { status: res.ok ? 500 : res.status, headers: { "Content-Type": "text/plain; charset=utf-8" } });
  }

  return new NextResponse(res.body, {
    headers: {
      "Content-Type": "application/pdf",
      "Content-Disposition": res.headers.get("content-disposition") ?? `attachment; filename="basket-${id}.pdf"`,
      "Cache-Control": "no-store",
    },
  });
}
