<?php

declare(strict_types=1);

namespace App\Auth;

/** The role to permission map. docs/RBAC.md is the source of truth. */
final class RolePermissions
{
    /** @return list<Permission> */
    public static function for(Role $role): array
    {
        return match ($role) {
            Role::Admin => [
                Permission::CatalogView,
                Permission::CatalogManage,
                Permission::PriceListsManage,
                Permission::CustomersView,
                Permission::CustomersManage,
                Permission::CustomersHold,
                Permission::OrdersView,
                Permission::OrdersSetWarehouse,
                Permission::OrdersCancelAny,
                Permission::OrdersInvoice,
                Permission::PickListsAssign,
                Permission::StockView,
                Permission::StockAdjust,
                Permission::TransfersManage,
                Permission::InvoicesView,
                Permission::InvoicesMarkPaid,
                Permission::InvoicesUnmarkPaid,
                Permission::InvoicesVoid,
                Permission::ReportsView,
                Permission::ImportsRun,
                Permission::UsersManage,
                Permission::AuditView,
            ],
            Role::SalesManager => [
                Permission::CatalogView,
                Permission::CustomersView,
                Permission::CustomersHold,
                Permission::OrdersView,
                Permission::OrdersSetWarehouse,
                Permission::OrdersCancelAny,
                Permission::OrdersApprove,
                Permission::OrdersInvoice,
                Permission::PickListsAssign,
                Permission::StockView,
                Permission::ReturnsApprove,
                Permission::InvoicesView,
                Permission::InvoicesMarkPaid,
                Permission::ReportsView,
            ],
            Role::SalesRep => [
                Permission::CatalogView,
                Permission::CustomersView,
                Permission::OrdersView,
                Permission::OrdersCreate,
                Permission::OrdersSubmit,
                Permission::OrdersSetWarehouse,
                Permission::OrdersCancelOwn,
                Permission::StockView,
                Permission::InvoicesView,
            ],
            Role::Warehouse => [
                Permission::CatalogView,
                Permission::PickListsWork,
                Permission::OrdersPackShip,
                Permission::StockView,
                Permission::StockReceive,
                Permission::StockCount,
                Permission::TransfersShip,
                Permission::ReturnsRecord,
                Permission::DevicesToken,
            ],
            Role::Customer => [
                Permission::CatalogView,
                Permission::OrdersView,
                Permission::OrdersCreate,
                Permission::OrdersSubmit,
                Permission::OrdersCancelOwn,
                Permission::InvoicesView,
            ],
        };
    }

    public static function allows(Role $role, Permission $permission): bool
    {
        return in_array($permission, self::for($role), true);
    }
}
