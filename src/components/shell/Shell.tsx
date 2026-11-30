"use client";

import { useState } from "react";
import { Bell, Menu, X } from "lucide-react";
import { Sidebar, type ShellUser } from "./Sidebar";

/** هيكل اللوحة: قائمة جانبية ثابتة على الكمبيوتر، ومنسدلة على الموبايل. */
export function Shell({ user, children }: { user: ShellUser; children: React.ReactNode }) {
  const [open, setOpen] = useState(false);

  return (
    <div className="flex min-h-screen">
      {/* كمبيوتر */}
      <aside className="sticky top-0 hidden h-screen w-64 shrink-0 lg:block">
        <Sidebar user={user} />
      </aside>

      {/* موبايل */}
      {open && (
        <div className="fixed inset-0 z-40 lg:hidden" role="dialog" aria-modal="true" aria-label="القائمة">
          <button className="absolute inset-0 bg-black/40" aria-label="إغلاق القائمة" onClick={() => setOpen(false)} />
          <aside className="absolute inset-y-0 start-0 w-72 shadow-xl">
            <Sidebar user={user} onNavigate={() => setOpen(false)} />
          </aside>
        </div>
      )}

      <div className="flex min-w-0 flex-1 flex-col">
        <header className="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-border bg-surface/90 px-4 backdrop-blur lg:px-8">
          <button
            className="inline-flex h-11 w-11 items-center justify-center rounded-xl hover:bg-brand-100 lg:hidden"
            onClick={() => setOpen((v) => !v)}
            aria-label={open ? "إغلاق القائمة" : "فتح القائمة"}
          >
            {open ? <X className="h-5 w-5" /> : <Menu className="h-5 w-5" />}
          </button>
          <p className="truncate text-sm text-muted">
            أهلاً، <span className="font-bold text-foreground">{user.name}</span>
          </p>
          <div className="flex-1" />
          <button
            className="relative inline-flex h-11 w-11 items-center justify-center rounded-xl text-brand-600 hover:bg-brand-100"
            aria-label="الإشعارات"
          >
            <Bell className="h-5 w-5" />
          </button>
        </header>

        <main className="flex-1 px-4 py-6 lg:px-8">{children}</main>
      </div>
    </div>
  );
}
