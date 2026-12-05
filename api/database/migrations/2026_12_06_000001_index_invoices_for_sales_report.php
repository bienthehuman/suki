<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The sales report reads unvoided invoices issued in a range (app/Reports/plans). Without this,
 * every database scans all invoices; with it, they read only the range, and the order id and
 * amount come from the index itself. The column order is SQL Server's own suggestion: equality
 * first, then the range. Rolls forward only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', fn (Blueprint $table) => $table->index(['voided_at', 'issued_at', 'order_id', 'amount']));
    }
};
