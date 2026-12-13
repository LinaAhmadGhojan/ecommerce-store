"use client";

import { useActionState, useState } from "react";
import { Eye, EyeOff, LogIn } from "lucide-react";
import { login } from "@/app/actions/auth";

const inputClass =
  "block h-12 w-full rounded-xl border border-border bg-background px-3 text-base outline-none transition focus:border-brand-600 focus:ring-2 focus:ring-brand-200 aria-[invalid=true]:border-red-500";

export function LoginForm({ next }: { next: string }) {
  const [state, action, pending] = useActionState(login, undefined);
  const [show, setShow] = useState(false);

  return (
    <form action={action} className="space-y-4" noValidate>
      <input type="hidden" name="next" value={next} />

      {state?.message && (
        <p className="rounded-xl bg-red-50 px-3 py-2 text-sm font-semibold text-red-700 dark:bg-red-950 dark:text-red-200" role="alert">
          {state.message}
        </p>
      )}

      <div>
        <label htmlFor="email" className="mb-1 block text-sm font-semibold">
          البريد الإلكتروني
        </label>
        <input
          id="email"
          name="email"
          type="email"
          dir="ltr"
          autoComplete="username"
          autoFocus
          defaultValue={state?.email}
          aria-invalid={!!state?.errors?.email}
          aria-describedby={state?.errors?.email ? "email-error" : undefined}
          className={`${inputClass} text-left`}
        />
        {state?.errors?.email && (
          <p id="email-error" className="mt-1 text-sm text-red-600">
            {state.errors.email}
          </p>
        )}
      </div>

      <div>
        <label htmlFor="password" className="mb-1 block text-sm font-semibold">
          كلمة المرور
        </label>
        <div className="relative">
          <input
            id="password"
            name="password"
            type={show ? "text" : "password"}
            dir="ltr"
            autoComplete="current-password"
            aria-invalid={!!state?.errors?.password}
            aria-describedby={state?.errors?.password ? "password-error" : undefined}
            className={`${inputClass} pl-12 text-left`}
          />
          <button
            type="button"
            onClick={() => setShow((v) => !v)}
            className="absolute inset-y-0 left-0 flex w-12 items-center justify-center text-muted hover:text-foreground"
            aria-label={show ? "إخفاء كلمة المرور" : "إظهار كلمة المرور"}
          >
            {show ? <EyeOff className="h-5 w-5" /> : <Eye className="h-5 w-5" />}
          </button>
        </div>
        {state?.errors?.password && (
          <p id="password-error" className="mt-1 text-sm text-red-600">
            {state.errors.password}
          </p>
        )}
      </div>

      <button
        type="submit"
        disabled={pending}
        className="flex h-12 w-full items-center justify-center gap-2 rounded-xl bg-brand-600 font-bold text-white transition hover:bg-brand-800 disabled:opacity-60"
      >
        <LogIn className="h-5 w-5" aria-hidden="true" />
        {pending ? "جارٍ الدخول…" : "دخول"}
      </button>
    </form>
  );
}
