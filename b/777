import {
  Banknote,
  LayoutDashboard,
  PackageSearch,
  Settings,
  ShoppingBasket,
  Truck,
  Users,
  type LucideIcon,
} from "lucide-react";

export type NavItem = {
  href: string;
  label: string;
  icon: LucideIcon;
  /** المرحلة في خطة البناء — للصفحات التي لم تُبنَ بعد */
  phase?: string;
};

/** القائمة الجانبية. الترتيب = أولوية العمل اليومي. */
export const NAV: NavItem[] = [
  { href: "/", label: "الرئيسية", icon: LayoutDashboard, phase: "D3" },
  { href: "/baskets", label: "السلال", icon: ShoppingBasket, phase: "D4" },
  { href: "/orders", label: "الطلبات", icon: PackageSearch, phase: "D5" },
  { href: "/customers", label: "الزبائن", icon: Users, phase: "D6" },
  { href: "/payments", label: "المدفوعات", icon: Banknote, phase: "D6" },
  { href: "/delivery", label: "التوصيل", icon: Truck, phase: "D5" },
  { href: "/settings", label: "الإعدادات", icon: Settings, phase: "D7" },
];
