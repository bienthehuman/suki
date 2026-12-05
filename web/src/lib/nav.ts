import {
  Boxes,
  ClipboardCheck,
  ClipboardList,
  FileText,
  type LucideIcon,
  Package,
  ShoppingCart,
  Store,
  Tags,
  Truck,
  Users,
  Warehouse,
  Inbox,
  Undo2,
  ScrollText,
  ChartColumn,
} from 'lucide-react';
import { can, type Role, type User } from './auth';

export type Section = {
  path: string;
  label: string;
  icon: LucideIcon;
  /** Shown when the user has any of these permissions (docs/RBAC.md). */
  anyOf: string[];
  /** The batch that builds the screen (docs/BUILD_PLAN.md). Until then it says so. */
  batch: string;
  /** What the screen is for, in one line. */
  purpose: string;
};

/** Every screen in the app, in sidebar order. Permissions decide who sees which. */
export const SECTIONS: Section[] = [
  {
    path: '/approvals',
    label: 'Approvals',
    icon: ClipboardCheck,
    anyOf: ['orders.approve'],
    batch: '2B',
    purpose: 'Orders over the credit limit or on hold, waiting for a decision.',
  },
  {
    path: '/pick-lists',
    label: 'Pick lists',
    icon: ClipboardList,
    anyOf: ['pick_lists.work', 'pick_lists.assign'],
    batch: '2C',
    purpose: 'Approved orders to pick, pack and ship.',
  },
  {
    path: '/catalog',
    label: 'Catalog',
    icon: Store,
    anyOf: ['orders.create'],
    batch: '2B',
    purpose: 'Products with your prices, and the cart.',
  },
  {
    path: '/orders',
    label: 'Orders',
    icon: ShoppingCart,
    anyOf: ['orders.view'],
    batch: '2B',
    purpose: 'Every order you can see, newest first, with its status.',
  },
  {
    path: '/invoices',
    label: 'Invoices',
    icon: FileText,
    anyOf: ['invoices.view'],
    batch: '2D',
    purpose: 'Invoices, what is paid, and what is overdue.',
  },
  {
    path: '/customers',
    label: 'Customers',
    icon: Users,
    anyOf: ['customers.view'],
    batch: '2B',
    purpose: 'Accounts, their credit and their holds.',
  },
  {
    path: '/stock',
    label: 'Stock',
    icon: Boxes,
    anyOf: ['stock.view'],
    batch: '2C',
    purpose: 'On hand, reserved and available, per warehouse.',
  },
  {
    path: '/transfers',
    label: 'Transfers',
    icon: Truck,
    anyOf: ['transfers.manage', 'transfers.ship'],
    batch: '2C',
    purpose: 'Stock moving between warehouses.',
  },
  {
    path: '/returns',
    label: 'Returns',
    icon: Undo2,
    anyOf: ['returns.record', 'returns.approve'],
    batch: '2D',
    purpose: 'Goods that came back from shipped orders, and the decision on each.',
  },
  {
    path: '/reports',
    label: 'Reports',
    icon: ChartColumn,
    anyOf: ['reports.view'],
    batch: '2E',
    purpose: 'Sales by customer and month, and who owes what.',
  },
  {
    path: '/products',
    label: 'Products',
    icon: Package,
    anyOf: ['catalog.manage'],
    batch: '2C',
    purpose: 'The catalog: add, change and deactivate products.',
  },
  {
    path: '/price-lists',
    label: 'Price lists',
    icon: Tags,
    anyOf: ['price_lists.manage'],
    batch: '2C',
    purpose: 'Price lists and their quantity tiers.',
  },
  {
    path: '/warehouses',
    label: 'Warehouses',
    icon: Warehouse,
    anyOf: ['catalog.manage'],
    batch: '2C',
    purpose: 'Warehouses, and which are taking orders.',
  },
  {
    path: '/users',
    label: 'Users',
    icon: Inbox,
    anyOf: ['users.manage'],
    batch: '2C',
    purpose: 'Who can sign in, and as what.',
  },
  {
    path: '/audit-log',
    label: 'Audit log',
    icon: ScrollText,
    anyOf: ['audit.view'],
    batch: '2D',
    purpose: 'Everything people did, and what it changed.',
  },
];

export function sectionsFor(user: User): Section[] {
  return SECTIONS.filter((s) => s.anyOf.some((p) => can(user, p)));
}

/** Where each role starts: the task it came to do (docs/DESIGN_SYSTEM.md, principle 1). */
const START: Record<Role, string> = {
  customer: '/catalog',
  sales_rep: '/orders',
  sales_manager: '/approvals',
  warehouse: '/pick-lists',
  admin: '/products',
};

export function startPath(user: User): string {
  return START[user.role];
}
