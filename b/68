"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useCallback, useEffect, useRef, useState } from "react";
import { Bell, BellRing, CheckCheck, Volume2, VolumeX } from "lucide-react";
import { timeAgo } from "@/lib/format";

type Alert = { id: number; type: string; title: string; body: string | null; href: string | null; loud: boolean; read: boolean; created_at: string | null };
type Feed = { unread: number; latest_id?: number; items: Alert[] };

const POLL_MS = 15_000;
const SOUND_KEY = "wasla-admin-sound";

/** صوت تنبيه قصير بلا ملفات (Web Audio) — نغمتان صاعدتان */
function chime() {
  try {
    const ctx = new AudioContext();
    [660, 880].forEach((freq, i) => {
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.frequency.value = freq;
      gain.gain.setValueAtTime(0.0001, ctx.currentTime + i * 0.18);
      gain.gain.exponentialRampToValueAtTime(0.25, ctx.currentTime + i * 0.18 + 0.02);
      gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + i * 0.18 + 0.3);
      osc.connect(gain).connect(ctx.destination);
      osc.start(ctx.currentTime + i * 0.18);
      osc.stop(ctx.currentTime + i * 0.18 + 0.32);
    });
    setTimeout(() => ctx.close(), 900);
  } catch {
    /* المتصفح منع الصوت قبل أول تفاعل — لا مشكلة */
  }
}

/**
 * جرس اللوحة (D8.1): يسأل كل 15 ثانية عن الجديد فقط (after_id)، صوت للطلب/الدفعة الجديدة،
 * العدد في عنوان التبويب، والقائمة تُعلَّم مقروءة عند فتحها.
 */
export function AlertBell() {
  const [open, setOpen] = useState(false);
  const [items, setItems] = useState<Alert[]>([]);
  const [unread, setUnread] = useState(0);
  const [sound, setSound] = useState(true);
  const latest = useRef(0);
  const first = useRef(true);
  const box = useRef<HTMLDivElement>(null);
  const pathname = usePathname();

  // تفضيل الصوت محفوظ في المتصفح
  useEffect(() => {
    try {
      // eslint-disable-next-line react-hooks/set-state-in-effect -- قراءة تفضيل محلي مرة واحدة عند التحميل
      setSound(localStorage.getItem(SOUND_KEY) !== "off");
    } catch {}
  }, []);

  const poll = useCallback(async () => {
    try {
      const res = await fetch(`/api/alerts${latest.current ? `?after_id=${latest.current}` : ""}`, { cache: "no-store" });
      if (!res.ok) return;
      const feed: Feed = await res.json();
      setUnread(feed.unread);
      if (feed.items.length) {
        const fresh = feed.items;
        setItems((prev) => [...fresh, ...prev.filter((p) => !fresh.some((f) => f.id === p.id))].slice(0, 30));
        // صوت فقط لما وصل بعد فتح الصفحة (لا عند التحميل الأول)
        if (!first.current && fresh.some((a) => a.loud && !a.read) && localStorage.getItem(SOUND_KEY) !== "off") chime();
      }
      latest.current = Math.max(latest.current, feed.latest_id ?? 0, ...feed.items.map((a) => a.id));
      first.current = false;
    } catch {
      /* انقطاع مؤقت — نحاول في الدورة التالية */
    }
  }, []);

  useEffect(() => {
    // أول جلب عند فتح الصفحة، ثم كل 15 ثانية (وفوراً عند العودة للتبويب)
    poll();
    const t = setInterval(() => document.visibilityState === "visible" && poll(), POLL_MS);
    const onVisible = () => document.visibilityState === "visible" && poll();
    document.addEventListener("visibilitychange", onVisible);
    return () => {
      clearInterval(t);
      document.removeEventListener("visibilitychange", onVisible);
    };
  }, [poll]);

  // العدد في عنوان التبويب: «(3) الطلبات · لوحة إدارة وصلة» — يُعاد بعد كل تنقّل لأن Next يضع عنوان الصفحة من جديد
  useEffect(() => {
    const apply = () => {
      const base = document.title.replace(/^\(\d+\)\s*/, "");
      const want = unread > 0 ? `(${unread}) ${base}` : base;
      if (document.title !== want) document.title = want;
    };
    apply();
    const t = setTimeout(apply, 300);
    return () => clearTimeout(t);
  }, [unread, pathname]);

  // إغلاق عند الضغط خارج القائمة أو Escape
  useEffect(() => {
    if (!open) return;
    const onDown = (e: MouseEvent) => box.current && !box.current.contains(e.target as Node) && setOpen(false);
    const onKey = (e: KeyboardEvent) => e.key === "Escape" && setOpen(false);
    document.addEventListener("mousedown", onDown);
    document.addEventListener("keydown", onKey);
    return () => {
      document.removeEventListener("mousedown", onDown);
      document.removeEventListener("keydown", onKey);
    };
  }, [open]);

  const markAll = async () => {
    const res = await fetch("/api/alerts", { method: "POST", headers: { "Content-Type": "application/json" }, body: "{}" });
    if (res.ok) {
      setUnread((await res.json()).unread ?? 0);
      setItems((prev) => prev.map((a) => ({ ...a, read: true })));
    }
  };

  const markOne = (id: number) => {
    setItems((prev) => prev.map((a) => (a.id === id ? { ...a, read: true } : a)));
    setUnread((n) => Math.max(0, n - 1));
    fetch("/api/alerts", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ ids: [id] }) });
  };

  const toggleSound = () => {
    const next = !sound;
    setSound(next);
    try {
      localStorage.setItem(SOUND_KEY, next ? "on" : "off");
    } catch {}
    if (next) chime();
  };

  return (
    <div ref={box} className="relative">
      <button
        type="button"
        onClick={() => setOpen((v) => !v)}
        aria-expanded={open}
        aria-label={unread > 0 ? `الإشعارات، ${unread} غير مقروء` : "الإشعارات"}
        className="relative inline-flex h-11 w-11 items-center justify-center rounded-xl text-brand-600 hover:bg-brand-100"
      >
        {unread > 0 ? <BellRing className="h-5 w-5" /> : <Bell className="h-5 w-5" />}
        {unread > 0 && (
          <span className="absolute end-1.5 top-1.5 min-w-5 rounded-full bg-red-600 px-1 text-center text-[0.7rem] font-bold leading-5 text-white">
            {unread > 99 ? "99+" : unread}
          </span>
        )}
      </button>

      {open && (
        <div role="dialog" aria-label="الإشعارات" className="absolute end-0 top-12 z-50 w-[min(92vw,24rem)] overflow-hidden rounded-2xl border border-border bg-surface shadow-2xl">
          <div className="flex items-center justify-between border-b border-border px-4 py-3">
            <p className="font-bold">الإشعارات</p>
            <div className="flex items-center gap-1">
              <button type="button" onClick={toggleSound} className="rounded-lg p-2 text-muted hover:bg-brand-50 dark:hover:bg-white/5" aria-label={sound ? "إيقاف صوت التنبيه" : "تشغيل صوت التنبيه"} title={sound ? "الصوت مفعّل" : "الصوت متوقف"}>
                {sound ? <Volume2 className="h-4 w-4" /> : <VolumeX className="h-4 w-4" />}
              </button>
              {unread > 0 && (
                <button type="button" onClick={markAll} className="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-sm font-semibold text-brand-600 hover:bg-brand-50 dark:hover:bg-white/5">
                  <CheckCheck className="h-4 w-4" aria-hidden="true" /> قراءة الكل
                </button>
              )}
            </div>
          </div>
          {items.length === 0 ? (
            <p className="p-6 text-center text-sm text-muted">لا إشعارات بعد.</p>
          ) : (
            <ul className="max-h-[60vh] divide-y divide-border overflow-y-auto">
              {items.map((a) => {
                const content = (
                  <>
                    <span className={`mt-1.5 h-2 w-2 shrink-0 rounded-full ${a.read ? "bg-transparent" : "bg-red-500"}`} aria-hidden="true" />
                    <span className="min-w-0 flex-1">
                      <span className={`block text-sm ${a.read ? "" : "font-bold"}`}>{a.title}</span>
                      {a.body && <span className="block truncate text-xs text-muted">{a.body}</span>}
                      <span className="block text-xs text-muted">{timeAgo(a.created_at)}</span>
                    </span>
                  </>
                );
                return (
                  <li key={a.id}>
                    {a.href ? (
                      <Link href={a.href} onClick={() => { if (!a.read) markOne(a.id); setOpen(false); }} className="flex gap-3 px-4 py-3 hover:bg-brand-50 dark:hover:bg-white/5">
                        {content}
                      </Link>
                    ) : (
                      <button type="button" onClick={() => !a.read && markOne(a.id)} className="flex w-full gap-3 px-4 py-3 text-start hover:bg-brand-50 dark:hover:bg-white/5">
                        {content}
                      </button>
                    )}
                  </li>
                );
              })}
            </ul>
          )}
        </div>
      )}
    </div>
  );
}
