/** أشكال ردود /api/v1/admin/baskets */

export type BasketRow = {
  id: number;
  reference: string;
  title: string;
  status: string;
  status_label: string;
  is_open: boolean;
  starts_at: string | null;
  ends_at: string | null;
  is_overdue: boolean;
  stage: string | null;
  stage_label: string | null;
  eta_from: string | null;
  eta_to: string | null;
  eta_note: string | null;
  closed_at: string | null;
  archived_at: string | null;
  profit_syp: number | null;
};

export type BasketListItem = BasketRow & {
  summary: { customers: number; pieces: number; due_syp: number; paid_syp: number; balance_syp: number };
};

export type BasketSummary = {
  customers: number;
  pieces: number;
  goods_aed: number;
  shein_total_aed: number | null;
  cartons_count: number | null;
  carton_fee_aed: number;
  suggested_cartons: { min: number; max: number } | null;
  shipping_aed: number;
  shipping_share_aed: number;
  total_aed: number;
  cost_syp: number;
  due_syp: number;
  paid_syp: number;
  balance_syp: number;
  cost_complete: boolean;
  margin_syp: number | null;
  customers_without_deposit: number;
  deposit_percent: number;
  unpriced_items: number;
};

export type BasketItem = {
  id: number;
  product_name: string;
  image_url: string | null;
  size: string | null;
  color: string | null;
  kind: "product" | "accessory";
  quantity: number;
  price_syp: number | null;
  price_aed: number | null;
  /** سعر القطعة بعملة الزبونة (null لو ليرة أو بلا سعر) — للتعديل */
  price_in_currency: number | null;
  sort_status: string;
  unit_syp?: number;
  line_syp?: number;
};

export type BasketCustomer = {
  id: number;
  status: string;
  customer: { id: number | null; name: string | null; phone: string | null };
  note: string | null;
  pieces: number;
  total_aed: number;
  due_syp: number;
  paid_syp: number;
  pending_syp: number;
  balance_syp: number;
  deposit_required_syp: number;
  unpriced_items: number;
  agreed_total_syp: number | null;
  pickup_location: string | null;
  /** عملة الزبونة داخل السلة: الأسعار والدفعات تُدخل بها وتُحوَّل لليرة بسعر صرف السلة */
  currency: "SYP" | "USD" | "AED";
  /** ما عليها/دفعته/باقيها بعملتها (null لو ليرة) */
  in_currency: { due: number; paid: number; balance: number; agreed_total: number | null } | null;
  items: BasketItem[];
  payments: { id: number; amount_syp: number; method: string; status: string; note: string | null; at: string | null }[];
};

export type BasketDetail = {
  basket: BasketRow & {
    exchange_rate: number;
    product_fee_syp: number;
    accessory_fee_syp: number;
    notes: string | null;
    closed_by: string | null;
  };
  summary: BasketSummary;
  customers: BasketCustomer[];
  stages: { key: string; name: string; default_days: number; done: boolean }[];
  events: { stage: string | null; name: string | null; at: string | null; note: string | null; by: string | null; notified: number }[];
};

/** نتيجة أي إجراء على السلة — تُعرض في النموذج */
export type ActionResult =
  | { ok: boolean; message?: string; errors?: Record<string, string>; customer?: { id: number; name: string; phone: string | null }; saved?: BasketCustomer }
  | undefined;

export type Currency = "SYP" | "USD" | "AED";
/** اسم العملة بالواجهة (ليرة افتراضياً) */
export const CURRENCY_LABELS: Record<Currency, string> = { SYP: "ل.س", USD: "$ دولار", AED: "د.إ درهم" };
export const CURRENCY_SHORT: Record<Currency, string> = { SYP: "ل.س", USD: "$", AED: "د.إ" };

export const PAYMENT_METHODS: Record<string, string> = {
  cash: "نقداً",
  sham_cash: "شام كاش",
  cash_on_delivery: "الدفع عند الاستلام",
  store_credit: "رصيد وصلة",
};
