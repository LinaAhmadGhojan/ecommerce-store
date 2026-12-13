/* eslint-disable @next/next/no-img-element */
/** شعار وصلة الأفقي الجديد (و بالكرة + وصلة WASLA) — نفس ملفات المتجر في public/brand. */
export function WaslaLogo({ className = "h-10 w-auto", light = false }: { className?: string; light?: boolean }) {
  return (
    <img
      src={light ? "/brand/wasla-id-horizontal-white.png" : "/brand/wasla-id-horizontal-on-light.png"}
      alt="وصلة WASLA"
      className={className}
      width={1124}
      height={481}
    />
  );
}
