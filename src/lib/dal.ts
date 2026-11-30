import "server-only";
import { cache } from "react";
import { redirect } from "next/navigation";
import { ApiError, apiFetch } from "./api";
import { getSessionToken } from "./session";

/** مفاتيح الصلاحيات كما في config/panel.php في Laravel */
export type Permission =
  | "dashboard.view"
  | "baskets.manage"
  | "orders.manage"
  | "express.manage"
  | "customers.manage"
  | "payments.manage"
  | "delivery.manage"
  | "marketers.manage"
  | "reports.view"
  | "settings.manage"
  | "staff.manage";

export type PanelUser = {
  id: number;
  name: string;
  email: string;
  role: string;
  role_label: string | null;
  permissions: Permission[];
};

/**
 * المستخدم الحالي حسب Laravel (مرة واحدة لكل طلب بفضل cache).
 * null = لا جلسة، أو التوكن انتهى/أُلغي/الحساب أُوقف.
 */
export const getCurrentUser = cache(async (): Promise<PanelUser | null> => {
  const token = await getSessionToken();
  if (!token) return null;

  try {
    const { user } = await apiFetch<{ user: PanelUser }>("/v1/admin/me", { token });
    return user;
  } catch (e) {
    if (e instanceof ApiError && (e.status === 401 || e.status === 403)) return null;
    throw e;
  }
});

/** لصفحات اللوحة: بلا مستخدم صالح ← صفحة الدخول. */
export async function requireUser(): Promise<PanelUser> {
  const user = await getCurrentUser();
  if (!user) redirect("/login?expired=1");
  return user;
}
