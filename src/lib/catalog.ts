/** أشكال ردود /api/v1/admin/catalog */

export type ProductRow = {
  id: number;
  name: string;
  image_url: string | null;
  price: number | null;
  price_syp: number | null;
  pricing_kind: "product" | "accessory";
  is_active: boolean;
  vendor: string | null;
  category: string | null;
  variants: number;
  stock_total: number;
  out_of_stock: number;
  sales_count: number;
};

export type ProductList = {
  data: ProductRow[];
  meta: { current_page: number; last_page: number; total: number };
  stats: { products: number; active: number; out_of_stock: number; low_stock: number };
};

export type CatalogOptions = {
  vendors: { id: number; name: string }[];
  categories: { id: number; name: string }[];
  brands: { id: number; name: string }[];
  rate: { aed_to_syp: number; product_fee_aed: number; accessory_fee_aed: number };
  low_stock: number;
};

export type ColorSize = { id: number; size_name: string; size_key: string; sku: string | null; price: number; price_syp: number; stock_qty: number };
export type ProductColor = { key: string; name: string; hex: string | null; images: { id: number; url: string }[]; sizes: ColorSize[] };

export type ProductDetail = {
  product: ProductRow & {
    description: string | null;
    vendor_id: number;
    category_id: number | null;
    brand_id: number | null;
    sale_price: number | null;
    sale_price_syp: number | null;
    pricing_type: "product" | "accessory" | null;
    is_featured: boolean;
    allow_return: boolean;
    allow_exchange: boolean;
    return_days: number | null;
    exchange_days: number | null;
    source_url: string | null;
  };
  colors: ProductColor[];
};

export type Taxonomy = {
  categories: { id: number; name: string; parent_id: number | null; is_active: boolean; products: number }[];
  brands: { id: number; name: string; is_active: boolean; products: number }[];
  vendors: { id: number; name: string; phone: string | null; status: string | null; is_open: boolean; commission_rate: number | null; products: number }[];
};

/** سعر الزبونة بالليرة = الدرهم × الصرف + رسم القطعة (نفس CurrencyService) */
export function customerSyp(aed: number, kind: "product" | "accessory", rate: CatalogOptions["rate"]): number {
  return Math.round(aed * rate.aed_to_syp) + Math.round(kind === "accessory" ? rate.accessory_fee_aed : rate.product_fee_aed);
}
