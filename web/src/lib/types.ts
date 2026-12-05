/** Shapes of the API's resources (api/openapi.json), as far as the web client uses them. */
import type { MoneyValue } from '../components/Money';
import type { Role } from './auth';

export type Page<T> = { data: T[]; meta: { next_cursor: string | null; prev_cursor: string | null; limit: number } };

export type Product = {
  id: number;
  sku: string;
  barcode: string;
  name: string;
  unit: string;
  is_active: boolean;
  /** Units that can be ordered now in the order's warehouse (D21). Left out when no warehouse applies. */
  available?: number;
  /** Staff only. */
  reorder_point?: number;
  price?: MoneyValue;
  tiers?: { min_qty: number; unit_price: MoneyValue }[];
};

export type OrderLine = {
  product_id: number;
  sku: string;
  name: string;
  unit: string;
  qty: number;
  unit_price: MoneyValue | null;
  line_total: MoneyValue | null;
};

export type OrderStatus =
  'draft' | 'pending_approval' | 'approved' | 'picking' | 'packed' | 'shipped' | 'invoiced' | 'cancelled' | 'rejected';

export type Order = {
  id: number;
  number: string;
  customer_id: number;
  customer_name: string;
  warehouse_id: number;
  status: OrderStatus;
  /** Send it back when changing or submitting the draft. */
  version: number;
  subtotal: MoneyValue | null;
  total: MoneyValue | null;
  placed_by: number;
  submitted_at: string | null;
  approved_at: string | null;
  shipped_at: string | null;
  cancelled_at: string | null;
  rejection_reason: string | null;
  cancellation_reason: string | null;
  /** The invoice that stands on an invoiced order; null otherwise. */
  invoice: { id: number; number: string } | null;
  lines: OrderLine[];
};

export type OrderSummary = {
  id: number;
  number: string;
  customer_id: number;
  customer_name: string;
  status: OrderStatus;
  /** Null until the order is submitted. */
  total: MoneyValue | null;
  submitted_at: string | null;
};

export type Customer = {
  id: number;
  code: string;
  name: string;
  is_active: boolean;
  is_on_hold: boolean;
  hold_reason: string | null;
  payment_terms_days: number;
  sales_rep_id: number | null;
  /** Null: they pay base prices. */
  price_list_id: number | null;
  /** Their home warehouse; null: the first active one. */
  warehouse_id: number | null;
  credit_limit: MoneyValue;
  /** Open orders plus unpaid invoices. */
  exposure: MoneyValue;
  /** Below zero when over the limit. */
  available_credit: MoneyValue;
};

/** One short line of a 409 insufficient-stock (docs/API.md). */
export type ShortLine = { product_id: number; requested: number; available: number; sku: string };

export type PickListLine = {
  id: number;
  product_id: number;
  sku: string;
  barcode: string;
  name: string;
  unit: string;
  qty_to_pick: number;
  qty_picked: number;
};

export type PickList = {
  id: number;
  order_id: number;
  order_number: string;
  order_status: OrderStatus;
  warehouse_id: number;
  status: 'open' | 'picked' | 'voided';
  /** The picker's user id; null until claimed or assigned. */
  assigned_to: number | null;
  assignee_name: string | null;
  lines: PickListLine[];
};

export type Warehouse = { id: number; code: string; name: string; is_active: boolean };

/** GET /stock-levels: one product in one warehouse. */
export type StockLevel = {
  product_id: number;
  warehouse_id: number;
  sku: string;
  barcode: string;
  name: string;
  unit: string;
  is_active: boolean;
  on_hand: number;
  reserved: number;
  available: number;
  reorder_point: number;
};

export type TransferStatus = 'open' | 'in_transit' | 'received' | 'cancelled';

export type TransferLine = {
  product_id: number;
  sku: string;
  name: string;
  qty: number;
  qty_received: number | null;
  lost: number;
  lost_reason: string | null;
};

export type Transfer = {
  id: number;
  number: string;
  from_warehouse_id: number;
  to_warehouse_id: number;
  status: TransferStatus;
  /** Why it was cancelled. */
  reason: string | null;
  created_at: string;
  shipped_at: string | null;
  received_at: string | null;
  cancelled_at: string | null;
  /** Left out of the list. */
  lines?: TransferLine[];
};

export type PriceList = { id: number; name: string; is_active: boolean };

export type PriceListItem = {
  id: number;
  product_id: number;
  sku: string;
  name: string;
  min_qty: number;
  unit_price: MoneyValue;
};

export type MovementType = 'receipt' | 'shipment' | 'return' | 'adjustment' | 'count' | 'transfer_out' | 'transfer_in';

export type StockMovement = {
  id: number;
  product_id: number;
  warehouse_id: number;
  /** Signed: positive came in, negative went out. */
  qty: number;
  type: MovementType;
  reason: string | null;
  reference_type: string | null;
  reference_id: number | null;
  /** Set on a reversal: the movement it undoes. */
  reverses_movement_id: number | null;
  created_by: number;
  created_at: string;
};

/** A user as an admin manages them (GET /users). */
export type Account = {
  id: number;
  name: string;
  email: string;
  role: Role;
  customer_id: number | null;
  customer_name: string | null;
  warehouse_id: number | null;
  is_active: boolean;
  last_login_at: string | null;
};

export type InvoiceStatus = 'open' | 'overdue' | 'paid' | 'void';

export type Invoice = {
  id: number;
  number: string;
  order_id: number;
  order_number: string;
  customer_id: number;
  customer_name: string;
  status: InvoiceStatus;
  amount: MoneyValue;
  issued_at: string;
  /** A date, Y-m-d, in Manila. */
  due_date: string;
  paid_at: string | null;
  voided_at: string | null;
  void_reason: string | null;
};

export type ReturnStatus = 'pending' | 'approved' | 'rejected';

/** Goods that came back from a shipped order (D14). No prices: warehouse staff see it too. */
export type OrderReturn = {
  id: number;
  number: string;
  order_id: number;
  order_number: string;
  customer_name: string;
  warehouse_id: number;
  status: ReturnStatus;
  /** Why the goods came back. */
  reason: string;
  rejection_reason: string | null;
  recorded_by_name: string;
  created_at: string;
  decided_at: string | null;
  /** Left out of the list. */
  lines?: { product_id: number; sku: string; name: string; unit: string; qty: number }[];
};

/** A shipped order of the user's warehouse, with what can still come back. */
export type Returnable = {
  order_id: number;
  order_number: string;
  customer_name: string;
  shipped_at: string | null;
  lines: {
    product_id: number;
    sku: string;
    name: string;
    unit: string;
    shipped: number;
    returned: number;
    pending: number;
    returnable: number;
  }[];
};

/** One thing that happened to an order, curated from the audit log. */
export type OrderEvent = {
  id: number;
  at: string;
  action: string;
  /** Null for staff when a customer is looking, and for what the system did itself. */
  actor_name: string | null;
  actor_role: Role | null;
  from: string | null;
  to: string | null;
  reason: string | null;
  /** The invoice or return number, or the picker a list was assigned to. */
  reference: string | null;
};

/** One audit row as written, for admins. */
export type AuditLogEntry = {
  id: number;
  action: string;
  subject_type: string;
  subject_id: number | null;
  actor_id: number | null;
  actor_name: string | null;
  before: Record<string, unknown> | null;
  after: Record<string, unknown> | null;
  ip: string | null;
  user_agent: string | null;
  created_at: string;
};

export type ImportStatus = 'pending' | 'running' | 'completed' | 'failed';

export type ImportRun = {
  id: number;
  type: 'products';
  file_name: string | null;
  status: ImportStatus;
  total_rows: number;
  imported_rows: number;
  failed_rows: number;
  has_error_report: boolean;
  /** Why a failed run stopped. */
  error: string | null;
  created_by: number;
  created_by_name: string;
  created_at: string;
  started_at: string | null;
  finished_at: string | null;
};

export type MonthAmount = { month: string; amount: MoneyValue };

export type SalesReport = {
  data: { customer_id: number; customer_name: string; months: MonthAmount[]; total: MoneyValue }[];
  meta: { from: string; to: string; months: string[]; totals: MonthAmount[]; total: MoneyValue };
};

export type AgingBuckets = {
  current: MoneyValue;
  days_1_30: MoneyValue;
  days_31_60: MoneyValue;
  days_61_90: MoneyValue;
  over_90: MoneyValue;
  total: MoneyValue;
};

export type AgingReport = {
  data: ({ customer_id: number; customer_name: string; invoices: number } & AgingBuckets)[];
  meta: { as_of: string; totals: { invoices: number } & AgingBuckets };
};

export type LowStockRow = {
  product_id: number;
  warehouse_id: number;
  warehouse_code: string;
  warehouse_name: string;
  sku: string;
  name: string;
  unit: string;
  on_hand: number;
  reserved: number;
  available: number;
  reorder_point: number;
  short: number;
  incoming: number;
};

export type StalePendingRow = {
  id: number;
  number: string;
  customer_id: number;
  customer_name: string;
  customer_on_hold: boolean;
  total: MoneyValue;
  lines: number;
  units: number;
  submitted_at: string;
  waiting_hours: number;
};
