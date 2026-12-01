<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* The credit check sums a customer's unpaid invoices on every submit. MySQL and MariaDB index foreign keys; PostgreSQL and SQL Server don't. Rolls forward only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', fn (Blueprint $table) => $table->index('order_id'));
    }
};
