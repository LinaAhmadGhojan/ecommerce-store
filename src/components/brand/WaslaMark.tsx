/** علامة وصلة (الحقيبة + علامة الصح) — من الشعار المعتمد. */
export function WaslaMark({ className = "h-9 w-9", light = false }: { className?: string; light?: boolean }) {
  const body = light ? "#ffffff" : "#016D77";
  return (
    <svg viewBox="240 150 520 560" className={className} aria-hidden="true">
      <path d="M385 300 C385 150 615 150 615 300" fill="none" stroke={body} strokeWidth="40" strokeLinecap="round" />
      <path
        d="M315 285 H685 a36 36 0 0 1 36 33 L748 520 C752 560 735 590 700 600 H590 L500 700 L410 600 H300 C265 590 248 560 252 520 L279 318 a36 36 0 0 1 36 -33 Z"
        fill={body}
      />
      <path d="M408 445 L474 511 L598 377" fill="none" stroke="#FFC933" strokeWidth="50" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
}
