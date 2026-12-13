"use server";

import { redirect } from "next/navigation";
import { ApiError, apiFetch } from "@/lib/api";
import { clearSession, getSessionToken, setSession } from "@/lib/session";

export type LoginState = {
  message?: string;
  errors?: { email?: string; password?: string };
  email?: string;
} | undefined;

/** يقبل فقط مساراً داخلياً (/orders) — لا روابط خارجية ولا //evil.com */
function safeNext(value: FormDataEntryValue | null): string {
  const next = typeof value === "string" ? value : "";
  return next.startsWith("/") && !next.startsWith("//") && !next.startsWith("/\\") && !next.startsWith("/login") ? next : "/";
}

export async function login(_state: LoginState, formData: FormData): Promise<LoginState> {
  const email = String(formData.get("email") ?? "").trim();
  const password = String(formData.get("password") ?? "");

  const errors: NonNullable<LoginState>["errors"] = {};
  if (!email) errors.email = "أدخلي البريد الإلكتروني.";
  else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) errors.email = "البريد الإلكتروني غير صحيح.";
  if (!password) errors.password = "أدخلي كلمة المرور.";
  if (errors.email || errors.password) return { errors, email };

  try {
    const res = await apiFetch<{ token: string; expires_at: string }>("/v1/admin/login", {
      method: "POST",
      body: { email, password },
    });
    await setSession(res.token, res.expires_at);
  } catch (e) {
    const message = e instanceof ApiError ? e.message : "حدث خطأ غير متوقع، حاولي مجدداً.";
    return { message, email };
  }

  redirect(safeNext(formData.get("next")));
}

export async function logout() {
  const token = await getSessionToken();
  if (token) {
    // إلغاء التوكن في Laravel؛ لو فشل (الخادم متوقف) نكمل الخروج محلياً
    await apiFetch("/v1/admin/logout", { method: "POST", token }).catch(() => undefined);
  }
  await clearSession();
  redirect("/login");
}
