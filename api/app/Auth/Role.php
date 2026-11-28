<?php

declare(strict_types=1);

namespace App\Auth;

enum Role: string
{
    case Admin = 'admin';
    case SalesManager = 'sales_manager';
    case SalesRep = 'sales_rep';
    case Warehouse = 'warehouse';
    case Customer = 'customer';
}
