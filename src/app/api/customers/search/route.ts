import { NextResponse, type NextRequest } from "next/server";
import { ApiError, apiFetch } from "@/lib/api";
import { getSessionToken } from "@/lib/session";

/**
 * بحث الزبائن لنافذة «إضافة زبونة» — المتصفح يسأل Next، و Next يسأل Laravel بتوكن الجلسة.
 * (التوكن لا يخرج من الخادم.)
 */
export async function GET(req: NextRequest) {
  const token = await getSessionToken();
  if (!token) return NextResponse.json({ data: [] }, { status: 401 });

  const q = req.nextUrl.searchParams.get("q") ?? "";
  try {
    const res = await apiFetch<{ data: { id: number; name: string; phone: string | null }[] }>(
      `/v1/admin/baskets/customers/search?q=${encodeURIComponent(q)}`,
      { token },
    );
    return NextResponse.json(res);
  } catch (e) {
    const status = e instanceof ApiError ? e.status : 500;
    return NextResponse.json({ data: [], message: e instanceof ApiError ? e.message : "تعذّر البحث" }, { status });
  }
}
