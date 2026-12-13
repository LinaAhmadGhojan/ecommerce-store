import { NextResponse, type NextRequest } from "next/server";
import { SESSION_COOKIE } from "@/lib/session-cookie";

/**
 * فحص سريع قبل كل صفحة: بلا كوكي جلسة ← صفحة الدخول.
 * التحقق الحقيقي (التوكن صالح؟ الحساب نشط؟) يتم في الخادم عبر getCurrentUser().
 */
export function proxy(req: NextRequest) {
  const { pathname, search } = req.nextUrl;
  const isLogin = pathname === "/login";
  const hasSession = req.cookies.has(SESSION_COOKIE);

  if (!isLogin && !hasSession) {
    const url = new URL("/login", req.nextUrl);
    if (pathname !== "/") url.searchParams.set("next", pathname + search);
    return NextResponse.redirect(url);
  }

  return NextResponse.next();
}

export const config = {
  // كل الصفحات ما عدا ملفات Next الداخلية والصور والأيقونات
  matcher: ["/((?!_next/static|_next/image|favicon.ico|.*\\.(?:png|jpg|jpeg|svg|webp|ico)$).*)"],
};
