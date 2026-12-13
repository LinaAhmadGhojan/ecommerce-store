/** شكل رد GET /api/v1/admin/overview — null = لا صلاحية لهذا الرقم */
export type Overview = {
  stats: {
    orders_today: { total: number; store: number; links: number; express: number } | null;
    open_baskets: number | null;
    customer_balance_syp: number | null;
    late: { total: number; store: number; links: number; express: number } | null;
  };
  todo: { key: string; label: string; count: number; href: string }[];
  recent: {
    type: "store" | "links" | "express";
    type_label: string;
    id: number;
    reference: string;
    customer: string | null;
    amount_syp: number | null;
    status: string;
    status_label: string;
    created_at: string | null;
  }[];
  generated_at: string;
};
