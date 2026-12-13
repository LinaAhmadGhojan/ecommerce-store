/** أشكال ردود /api/v1/admin/orders */

export type OrderType = "store" | "links" | "express";

export type OrderRow = {
  type: OrderType;
  type_label: string;
  id: number;
  reference: string;
  customer: { id: number | null; name: string | null; phone: string | null };
  status: string;
  status_label: string;
  finished: boolean;
  is_late: boolean;
  amount_syp: number | null;
  basket_id: number | null;
  created_at: string | null;
  updated_at: string | null;
};

export type OrderList = {
  data: OrderRow[];
  meta: { page: number; last_page: number; total: number; per_page: number };
  types: { key: OrderType; label: string }[];
};

export type OrderDetail = {
  type: OrderType;
  order: {
    id: number;
    reference: string;
    status: string;
    status_label: string;
    is_late: boolean;
    created_at: string | null;
    customer_notes?: string | null;
    [k: string]: unknown;
  };
  customer: { id: number; name: string; phone: string | null; email: string | null } | null;
  items: { name: string; variant: string | null; image_url: string | null; quantity: number | null; unit_syp: number | null; line_syp: number | null }[];
  // إكسبرس: تفصيل السعر كما حُسب للزبونة
  quote?: { lines: { label: string; amount_syp: number }[]; total_syp: number | null; note: string | null };
  next: { status: string; label: string }[];
  // متجر
  address?: Record<string, string> | null;
  payment?: { method: string; status: string; amount_syp: number; receipt_url: string | null } | null;
  driver?: { id: number; name: string; phone: string | null } | null;
  failure_reasons?: { key: string; label: string }[];
  timeline?: { status: string; title: string; note: string | null; by: string | null; internal: boolean; at: string | null }[];
  // روابط
  basket?: { id: number; title: string; status_label: string; eta_from: string | null; eta_to: string | null } | null;
  payments?: { amount_syp: number; method: string; status: string; at: string | null }[];
};

export const TYPE_ICONS_LABEL: Record<OrderType, string> = { store: "متجر", links: "رابط", express: "إكسبرس" };

/** لون شارة الحالة: منتهية رمادي، ملغاة أحمر، متأخرة أحمر، غير ذلك ذهبي/أخضر */
export function statusTone(row: { status: string; finished: boolean; is_late: boolean }): string {
  if (["cancelled", "rejected", "failed_delivery", "returned"].includes(row.status)) return "bg-red-100 text-red-700";
  if (row.finished) return "bg-brand-100 text-brand-800";
  if (row.is_late) return "bg-red-100 text-red-700";
  return "bg-gold-100 text-gold-600";
}

/** حالات خطيرة تحتاج تأكيداً قبل الضغط */
export const DESTRUCTIVE = new Set(["cancelled", "returned", "failed_delivery"]);
