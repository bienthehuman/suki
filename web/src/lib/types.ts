/** Shapes of the API's resources (api/openapi.json), as far as the web client uses them. */
import type { MoneyValue } from '../components/Money';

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
  lines: PickListLine[];
};
