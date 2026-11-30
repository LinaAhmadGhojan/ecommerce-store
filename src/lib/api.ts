import "server-only";

/**
 * عميل Laravel API — يعمل على الخادم فقط (Server Components و Route Handlers).
 * التوكن لا يصل للمتصفح أبداً: يُقرأ من كوكي httpOnly في المرحلة D2.1 ويُمرَّر هنا.
 */

const BASE_URL = process.env.WASLA_API_URL;

/** خطأ من الـ API برسالة عربية جاهزة للعرض. */
export class ApiError extends Error {
  constructor(
    public status: number,
    message: string,
    public errors?: Record<string, string[]>,
  ) {
    super(message);
    this.name = "ApiError";
  }
}

const STATUS_MESSAGES: Record<number, string> = {
  401: "انتهت الجلسة، سجّلي الدخول من جديد.",
  403: "ليس لديك صلاحية لهذا الإجراء.",
  404: "العنصر غير موجود.",
  419: "انتهت صلاحية الصفحة، حدّثيها وحاولي مجدداً.",
  422: "بعض البيانات غير صحيحة.",
  429: "محاولات كثيرة، انتظري دقيقة.",
  500: "حدث خطأ في الخادم، حاولي لاحقاً.",
};

type ApiOptions = Omit<RequestInit, "body"> & {
  token?: string;
  body?: unknown;
};

export async function apiFetch<T>(path: string, { token, body, headers, ...init }: ApiOptions = {}): Promise<T> {
  if (!BASE_URL) {
    throw new ApiError(500, "لم يُضبط WASLA_API_URL في ملف .env.local");
  }

  // FormData (صور) تُرسل كما هي ويضع fetch حدود multipart بنفسه؛ غير ذلك JSON
  const isForm = typeof FormData !== "undefined" && body instanceof FormData;

  let res: Response;
  try {
    res = await fetch(`${BASE_URL.replace(/\/$/, "")}/${path.replace(/^\//, "")}`, {
      ...init,
      headers: {
        Accept: "application/json",
        ...(body !== undefined && !isForm ? { "Content-Type": "application/json" } : {}),
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
        ...headers,
      },
      body: body === undefined ? undefined : isForm ? (body as FormData) : JSON.stringify(body),
      cache: "no-store",
    });
  } catch {
    throw new ApiError(503, "تعذّر الاتصال بخادم وصلة. تأكدي أن Laravel يعمل.");
  }

  const data = await res.json().catch(() => null);

  if (!res.ok) {
    const message = (data && typeof data.message === "string" && data.message) || STATUS_MESSAGES[res.status] || "حدث خطأ غير متوقع.";
    throw new ApiError(res.status, message, data?.errors);
  }

  return data as T;
}

/**
 * روابط الصور من Laravel تُبنى على APP_URL، وقد يختلف عن عنوان الـ API الفعلي محلياً.
 * نأخذ المسار فقط (/storage/…) ونركّبه على أصل WASLA_API_URL.
 */
export function mediaUrl(url: string | null): string | null {
  if (!url || !BASE_URL) return url;
  try {
    const path = new URL(url).pathname;
    return new URL(path, new URL(BASE_URL).origin).toString();
  } catch {
    return url;
  }
}
