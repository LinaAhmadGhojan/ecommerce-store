"use client";

import { useActionState, useState, useTransition } from "react";
import { KeyRound, UserPlus } from "lucide-react";
import { createStaff, resetStaffPassword, updateStaff } from "@/app/actions/settings";
import { btn, FormMessage, inputCls, Label } from "@/components/ui/form";
import type { ActionResult } from "@/lib/baskets";
import { timeAgo } from "@/lib/format";

export type StaffRow = { id: number; name: string; email: string; phone: string | null; role: string; role_label: string; is_active: boolean; telegram_user_id: number | null; last_seen_at: string | null };
export type RoleInfo = { key: string; label: string; permissions: string[] };

export function StaffManager({ staff, roles, meId }: { staff: StaffRow[]; roles: RoleInfo[]; meId: number }) {
  const [adding, setAdding] = useState(false);
  const [state, action, pending] = useActionState(async (p: ActionResult, f: FormData) => {
    const r = await createStaff(p, f);
    if (r?.ok) setAdding(false);
    return r;
  }, undefined);

  return (
    <div className="space-y-4">
      <FormMessage state={state} />
      {!adding ? (
        <button type="button" onClick={() => setAdding(true)} className={btn.primary}>
          <UserPlus className="h-5 w-5" aria-hidden="true" /> إضافة حساب
        </button>
      ) : (
        <form action={action} className="space-y-3 rounded-xl border-2 border-brand-400 p-4">
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div>
              <Label htmlFor="s-name">الاسم</Label>
              <input id="s-name" name="name" required className={inputCls} />
            </div>
            <div>
              <Label htmlFor="s-role">الدور</Label>
              <select id="s-role" name="role" required defaultValue="staff" className={inputCls}>
                {roles.map((r) => (
                  <option key={r.key} value={r.key}>{r.label}</option>
                ))}
              </select>
            </div>
            <div>
              <Label htmlFor="s-email">البريد (للدخول)</Label>
              <input id="s-email" name="email" type="email" required dir="ltr" className={`${inputCls} text-left`} />
            </div>
            <div>
              <Label htmlFor="s-phone">الهاتف (اختياري)</Label>
              <input id="s-phone" name="phone" inputMode="tel" dir="ltr" className={`${inputCls} text-left`} />
            </div>
            <div className="sm:col-span-2">
              <Label htmlFor="s-pass">كلمة المرور (10 أحرف على الأقل)</Label>
              <input id="s-pass" name="password" type="password" required minLength={10} autoComplete="new-password" dir="ltr" className={`${inputCls} text-left`} />
              <p className="mt-1 text-xs text-muted">أعطيها كلمة المرور شخصياً، لا عبر مجموعة أو قناة.</p>
            </div>
          </div>
          <div className="flex gap-2">
            <button type="submit" disabled={pending} className={btn.primary}>{pending ? "جارٍ الإضافة…" : "إضافة"}</button>
            <button type="button" onClick={() => setAdding(false)} className={btn.ghost}>إلغاء</button>
          </div>
        </form>
      )}

      <ul className="divide-y divide-border">
        {staff.map((u) => (
          <StaffItem key={u.id} u={u} roles={roles} isMe={u.id === meId} />
        ))}
      </ul>

      <details className="rounded-xl bg-background p-3 text-sm">
        <summary className="cursor-pointer font-semibold">ماذا يرى كل دور؟</summary>
        <ul className="mt-2 space-y-1">
          {roles.map((r) => (
            <li key={r.key}><b>{r.label}:</b> <span className="text-muted">{r.permissions.join("، ") || "تطبيق المندوب فقط"}</span></li>
          ))}
        </ul>
      </details>
    </div>
  );
}

function StaffItem({ u, roles, isMe }: { u: StaffRow; roles: RoleInfo[]; isMe: boolean }) {
  const [pending, start] = useTransition();
  const [msg, setMsg] = useState<ActionResult>(undefined);
  const [pw, setPw] = useState(false);
  const [pwState, pwAction, pwPending] = useActionState(async (p: ActionResult, f: FormData) => {
    const r = await resetStaffPassword(u.id, p, f);
    if (r?.ok) setPw(false);
    return r;
  }, undefined);

  return (
    <li className={`py-3 ${u.is_active ? "" : "opacity-60"}`}>
      <div className="flex flex-wrap items-center gap-3">
        <div className="min-w-0 flex-1">
          <p className="font-semibold">
            {u.name} {isMe && <span className="text-xs text-muted">(أنتِ)</span>}
            {!u.is_active && <span className="ms-2 rounded-full bg-red-100 px-2 py-0.5 text-xs font-bold text-red-700">موقوف</span>}
          </p>
          <p className="text-xs text-muted">
            <span dir="ltr">{u.email}</span>
            {u.last_seen_at ? ` · آخر استخدام ${timeAgo(u.last_seen_at)}` : " · لم يدخل اللوحة بعد"}
          </p>
        </div>
        <label className="sr-only" htmlFor={`role-${u.id}`}>الدور</label>
        <select
          id={`role-${u.id}`}
          defaultValue={u.role}
          disabled={isMe || pending}
          onChange={(e) => start(async () => setMsg(await updateStaff(u.id, { role: e.target.value })))}
          className="h-10 rounded-xl border border-border bg-surface px-2 text-sm"
        >
          {roles.map((r) => (
            <option key={r.key} value={r.key}>{r.label}</option>
          ))}
        </select>
        {!isMe && (
          <button
            type="button"
            disabled={pending}
            onClick={() => {
              if (u.is_active && !confirm(`إيقاف حساب ${u.name}؟ سيخرج من اللوحة فوراً.`)) return;
              start(async () => setMsg(await updateStaff(u.id, { is_active: !u.is_active })));
            }}
            className={u.is_active ? `${btn.danger} min-h-10 text-sm` : `${btn.ghost} min-h-10 text-sm`}
          >
            {u.is_active ? "إيقاف" : "تفعيل"}
          </button>
        )}
        <button type="button" onClick={() => setPw((v) => !v)} className={`${btn.ghost} min-h-10 text-sm`} aria-label={`تغيير كلمة مرور ${u.name}`}>
          <KeyRound className="h-4 w-4" aria-hidden="true" />
        </button>
      </div>
      <FormMessage state={msg ?? pwState} />
      {u.role !== "driver" && (
        <form
          action={(f) => {
            const v = String(f.get("tg") ?? "").replace(/\D/g, "");
            start(async () => setMsg(await updateStaff(u.id, { telegram_user_id: v ? Number(v) : null })));
          }}
          className="mt-2 flex items-center gap-2 text-sm"
        >
          <label htmlFor={`tg-${u.id}`} className="shrink-0 text-muted">تلغرام:</label>
          <input
            key={u.telegram_user_id ?? "none"}
            id={`tg-${u.id}`}
            name="tg"
            inputMode="numeric"
            dir="ltr"
            defaultValue={u.telegram_user_id ?? ""}
            placeholder="الرقم الذي يرسله البوت لها"
            className="h-9 w-48 rounded-lg border border-border bg-surface px-2 text-left"
          />
          <button type="submit" disabled={pending} className="rounded-lg border border-border px-2 py-1 font-semibold">ربط</button>
          {u.telegram_user_id && <span className="text-brand-600">✓ مربوط</span>}
        </form>
      )}
      {pw && (
        <form action={pwAction} className="mt-2 flex gap-2">
          <label htmlFor={`pw-${u.id}`} className="sr-only">كلمة مرور جديدة</label>
          <input id={`pw-${u.id}`} name="password" type="password" required minLength={10} autoComplete="new-password" placeholder="كلمة مرور جديدة (10+)" dir="ltr" className={`${inputCls} flex-1 text-left`} />
          <button type="submit" disabled={pwPending} className={btn.primary}>{pwPending ? "…" : "تغيير"}</button>
        </form>
      )}
    </li>
  );
}
