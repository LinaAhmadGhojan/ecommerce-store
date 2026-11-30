/** أرقام بخط عربي لكن بأرقام لاتينية مع فواصل الآلاف: 1,250,000 */
const numberFmt = new Intl.NumberFormat("ar-u-nu-latn");

export function formatNumber(n: number): string {
  return numberFmt.format(n);
}

export function formatSyp(n: number): string {
  return `${numberFmt.format(n)} ل.س`;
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
