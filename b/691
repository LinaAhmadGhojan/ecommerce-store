import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { WaslaMark } from "@/components/brand/WaslaMark";
import { getCurrentUser } from "@/lib/dal";
import { LoginForm } from "./LoginForm";

export const metadata: Metadata = { title: "تسجيل الدخول" };

export default async function LoginPage({ searchParams }: PageProps<"/login">) {
  // مسجّلة دخول فعلاً ← للرئيسية
  if (await getCurrentUser()) redirect("/");

  const { next, expired } = await searchParams;

  return (
    <main className="flex min-h-screen items-center justify-center bg-gradient-to-b from-brand-800 to-brand-900 px-4 py-10">
      <div className="w-full max-w-sm">
        <div className="mb-6 flex flex-col items-center gap-3 text-white">
          <WaslaMark light className="h-16 w-16" />
          <div className="text-center">
            <h1 className="text-2xl font-extrabold">وصلة</h1>
            <p className="text-sm text-white/70">لوحة الإدارة</p>
          </div>
        </div>

        <div className="rounded-2xl bg-surface p-6 shadow-xl">
          <h2 className="mb-1 text-lg font-bold">تسجيل الدخول</h2>
          <p className="mb-5 text-sm text-muted">ادخلي ببريدك وكلمة المرور.</p>
          {expired === "1" && (
            <p className="mb-4 rounded-xl bg-gold-100 px-3 py-2 text-sm text-gold-600" role="status">
              انتهت الجلسة، سجّلي الدخول من جديد.
            </p>
          )}
          <LoginForm next={typeof next === "string" ? next : ""} />
        </div>
      </div>
    </main>
  );
}
