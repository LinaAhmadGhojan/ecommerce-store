import { NextResponse, type NextRequest } from "next/server";
import { ApiError, apiFetch } from "@/lib/api";
import { getSessionToken } from "@/lib/session";

/**
 * جرس اللوحة — المتصفح يسأل Next كل 15 ثانية، و Next يسأل Laravel بتوكن الجلسة (التوكن لا يخرج من الخادم).
 * GET  ?after_id=  ← الإشعارات الجديدة + عدد غير المقروء
 * POST {ids?}      ← تعليم كمقروء
 */
async function proxy(path: string, init: Parameters<typeof apiFetch>[1] = {}) {
  const token = await getSessionToken();
  if (!token) return NextResponse.json({ unread: 0, items: [] }, { status: 401 });

  try {
    return NextResponse.json(await apiFetch(path, { ...init, token }));
  } catch (e) {
    const status = e instanceof ApiError ? e.status : 500;
    return NextResponse.json({ unread: 0, items: [], message: e instanceof ApiError ? e.message : "تعذّر تحميل الإشعارات" }, { status });
  }
}

export async function GET(req: NextRequest) {
  const after = req.nextUrl.searchParams.get("after_id");
  return proxy(`/v1/admin/alerts${after && /^\d+$/.test(after) ? `?after_id=${after}` : ""}`);
}

export async function POST(req: NextRequest) {
  const body = await req.json().catch(() => ({}));
  const ids = Array.isArray(body?.ids) ? body.ids.filter((n: unknown) => Number.isInteger(n)) : undefined;
  return proxy("/v1/admin/alerts/read", { method: "POST", body: ids ? { ids } : {} });
}
