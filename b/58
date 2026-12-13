/**
 * علامة وصلة: الحقيبة + علامة الصح الصفراء + الدبوس تحتها.
 * ring = الدائرة الشفافة حول الحقيبة (متل الشعار المعتمد).
 * الصح بتنرسم عند الظهور، والحقيبة بتتهز شوي عند المرور (wasla-* بـ globals.css).
 */
export function WaslaMark({
  className = "h-9 w-9",
  light = false,
  ring = false,
}: {
  className?: string;
  light?: boolean;
  ring?: boolean;
}) {
  const body = light ? "#ffffff" : "#0D8693";
  return (
    <svg viewBox={ring ? "170 100 660 660" : "240 150 520 560"} className={`wasla-mark ${className}`} aria-hidden="true">
      {ring && (
        <circle
          cx="500"
          cy="430"
          r="318"
          fill={light ? "rgba(255,255,255,0.16)" : "rgba(13,134,147,0.10)"}
          stroke={light ? "rgba(255,255,255,0.35)" : "rgba(13,134,147,0.30)"}
          strokeWidth="6"
        />
      )}
      <g className="wasla-bag">
        <path d="M385 300 C385 150 615 150 615 300" fill="none" stroke={body} strokeWidth="40" strokeLinecap="round" />
        <path
          d="M315 285 H685 a36 36 0 0 1 36 33 L748 520 C752 560 735 590 700 600 H590 L500 700 L410 600 H300 C265 590 248 560 252 520 L279 318 a36 36 0 0 1 36 -33 Z"
          fill={body}
        />
        <path
          className="wasla-check"
          d="M408 445 L474 511 L598 377"
          fill="none"
          stroke="#FFC933"
          strokeWidth="50"
          strokeLinecap="round"
          strokeLinejoin="round"
        />
      </g>
    </svg>
  );
}
