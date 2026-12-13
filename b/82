import {
  Banknote,
  HeartHandshake,
  PiggyBank,
  LayoutDashboard,
  PackageSearch,
  Settings,
  Store,
  ShoppingBasket,
  Truck,
  Users,
  type LucideIcon,
} from "lucide-react";
import type { Permission } from "./dal";

export type NavItem = {
  href: string;
  label: string;
  icon: LucideIcon;
  /** الصلاحية المطلوبة لرؤية الرابط (من config/panel.php) */
  permission: Permission;
  /** المرحلة في خطة البناء — للصفحات التي لم تُبنَ بعد */
  phase?: string;
};

/** القائمة الجانبية. الترتيب = أولوية العمل اليومي. */
export const NAV: NavItem[] = [
  { href: "/", label: "الرئيسية", icon: LayoutDashboard, permission: "dashboard.view", phase: "D3" },
  { href: "/baskets", label: "السلال", icon: ShoppingBasket, permission: "baskets.manage", phase: "D4" },
  { href: "/orders", label: "الطلبات", icon: PackageSearch, permission: "orders.manage", phase: "D5" },
  { href: "/store", label: "المتجر", icon: Store, permission: "catalog.manage" },
  { href: "/customers", label: "الزبائن", icon: Users, permission: "customers.manage", phase: "D6" },
  { href: "/payments", label: "المدفوعات", icon: Banknote, permission: "payments.manage", phase: "D6" },
  { href: "/marketers", label: "المسوّقات", icon: HeartHandshake, permission: "marketers.manage", phase: "D6" },
  { href: "/fund", label: "الصندوق", icon: PiggyBank, permission: "fund.manage" },
  { href: "/delivery", label: "التوصيل", icon: Truck, permission: "delivery.manage", phase: "D5" },
  { href: "/settings", label: "الإعدادات", icon: Settings, permission: "settings.manage", phase: "D7" },
];

export function navFor(permissions: readonly string[]): NavItem[] {
  return NAV.filter((item) => permissions.includes(item.permission));
}
