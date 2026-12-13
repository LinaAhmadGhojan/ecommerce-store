import { WaslaMark } from "./WaslaMark";

/**
 * الشعار الكامل: الحقيبة بالدائرة + «وصلة» مع الابتسامة الصفراء تحتها.
 * stacked = الحقيبة فوق الكلمة (صفحة الدخول)، وإلا جنب بعض (القائمة الجانبية).
 */
export function WaslaLogo({
  light = false,
  stacked = false,
  markClassName,
  wordClassName,
}: {
  light?: boolean;
  stacked?: boolean;
  markClassName?: string;
  wordClassName?: string;
}) {
  return (
    <span className={`wasla-logo inline-flex items-center ${stacked ? "flex-col gap-2" : "gap-2.5"}`}>
      <WaslaMark light={light} ring className={markClassName ?? (stacked ? "h-24 w-24" : "h-12 w-12")} />
      <span className="inline-flex flex-col items-center leading-none">
        <span
          className={`font-extrabold ${light ? "text-white" : "text-brand-600"} ${wordClassName ?? (stacked ? "text-4xl" : "text-2xl")}`}
        >
          وصلة
        </span>
        <svg viewBox="0 0 120 18" className="-mt-0.5 h-2.5 w-full" aria-hidden="true">
          <path className="wasla-smile" d="M5 5 Q58 19 113 5" fill="none" stroke="#FFC933" strokeWidth="5" strokeLinecap="round" />
        </svg>
      </span>
    </span>
  );
}
