<?php

declare(strict_types=1);

namespace App\Auth;

/** Mirrors the permission matrix in docs/RBAC.md (doc-matched by a test). */
enum Permission: string
{
    case CatalogView = 'catalog.view';
    case CatalogManage = 'catalog.manage';
    case PriceListsManage = 'price_lists.manage';
    case CustomersView = 'customers.view';
    case CustomersManage = 'customers.manage';
    case CustomersHold = 'customers.hold';
    case OrdersView = 'orders.view';
    case OrdersCreate = 'orders.create';
    case OrdersSubmit = 'orders.submit';
    case OrdersSetWarehouse = 'orders.set_warehouse';
    case OrdersCancelOwn = 'orders.cancel_own';
    case OrdersCancelAny = 'orders.cancel_any';
    case OrdersApprove = 'orders.approve';
    case OrdersInvoice = 'orders.invoice';
    case PickListsWork = 'pick_lists.work';
    case PickListsAssign = 'pick_lists.assign';
    case OrdersPackShip = 'orders.pack_ship';
    case StockView = 'stock.view';
    case StockReceive = 'stock.receive';
    case StockCount = 'stock.count';
    case StockAdjust = 'stock.adjust';
    case TransfersManage = 'transfers.manage';
    case TransfersShip = 'transfers.ship';
    case ReturnsRecord = 'returns.record';
    case ReturnsApprove = 'returns.approve';
    case InvoicesView = 'invoices.view';
    case InvoicesMarkPaid = 'invoices.mark_paid';
    case InvoicesUnmarkPaid = 'invoices.unmark_paid';
    case InvoicesVoid = 'invoices.void';
    case ReportsView = 'reports.view';
    case ImportsRun = 'imports.run';
    case UsersManage = 'users.manage';
    case AuditView = 'audit.view';
    case DevicesToken = 'devices.token';
}
