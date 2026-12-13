/** أرقام بخط عربي لكن بأرقام لاتينية مع فواصل الآلاف: 1,250,000 */
const numberFmt = new Intl.NumberFormat("ar-u-nu-latn");

export function formatNumber(n: number): string {
  return numberFmt.format(n);
}

export function formatSyp(n: number): string {
  return `${numberFmt.format(n)} ل.س`;
}

export function formatAed(n: number): string {
  return `${new Intl.NumberFormat("ar-u-nu-latn", { maximumFractionDigits: 2 }).format(n)} د.إ`;
}

// ar-SY: أسماء الأشهر الشامية (تشرين الثاني، كانون الأول…) بدل نوفمبر/ديسمبر
const dayFmt = new Intl.DateTimeFormat("ar-SY-u-nu-latn", { day: "numeric", month: "long" });

/** «24 كانون الأول» */
export function formatDay(iso: string | null): string {
  return iso ? dayFmt.format(new Date(iso)) : "—";
}

/** مدى موعد: «24–26 كانون الأول» */
export function formatRange(from: string | null, to: string | null): string {
  if (!from) return "—";
  if (!to || to === from) return formatDay(from);
  const a = new Date(from);
  const b = new Date(to);
  return a.getMonth() === b.getMonth() ? `${a.getDate()}–${formatDay(to)}` : `${formatDay(from)} – ${formatDay(to)}`;
}

const relFmt = new Intl.RelativeTimeFormat("ar", { numeric: "auto" });

/** «قبل 5 دقائق»، «أمس»… */
export function timeAgo(iso: string | null, now = Date.now()): string {
  if (!iso) return "";
  const diff = (new Date(iso).getTime() - now) / 1000;
  const abs = Math.abs(diff);
  if (abs < 60) return "الآن";
  if (abs < 3600) return relFmt.format(Math.round(diff / 60), "minute");
  if (abs < 86400) return relFmt.format(Math.round(diff / 3600), "hour");
  return relFmt.format(Math.round(diff / 86400), "day");
}
