"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { NAV } from "@/lib/nav";
import { WaslaMark } from "@/components/brand/WaslaMark";

function isActive(pathname: string, href: string) {
  return href === "/" ? pathname === "/" : pathname === href || pathname.startsWith(`${href}/`);
}

export function Sidebar({ onNavigate }: { onNavigate?: () => void }) {
  const pathname = usePathname();

  return (
    <nav aria-label="القائمة الرئيسية" className="flex h-full flex-col bg-gradient-to-b from-brand-800 to-brand-900 text-white">
      <div className="flex items-center gap-3 border-b border-white/10 px-5 py-5">
        <WaslaMark light className="h-10 w-10" />
        <div>
          <p className="text-lg font-extrabold leading-tight">وصلة</p>
          <p className="text-xs text-white/70">لوحة الإدارة</p>
        </div>
      </div>

      <ul className="flex-1 space-y-1 p-3">
        {NAV.map(({ href, label, icon: Icon }) => {
          const active = isActive(pathname, href);
          return (
            <li key={href}>
              <Link
                href={href}
                onClick={onNavigate}
                aria-current={active ? "page" : undefined}
                className={`flex min-h-11 items-center gap-3 rounded-xl px-3 text-[0.95rem] font-semibold transition-colors ${
                  active ? "bg-white/15 text-white" : "text-white/80 hover:bg-white/10 hover:text-white"
                }`}
              >
                <Icon className={`h-5 w-5 shrink-0 ${active ? "text-gold-400" : ""}`} aria-hidden="true" />
                {label}
              </Link>
            </li>
          );
        })}
      </ul>

      <p className="px-5 pb-5 text-xs text-white/50">الإصدار 0.1 · قيد البناء</p>
    </nav>
  );
}
