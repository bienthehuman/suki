<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/* Orders, pick lists and invoices. See docs/DATA_MODEL.md. Rolls forward only. */
return new class extends Migration
{
    public function up(): void
    {

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('warehouse_id')->constrained();
            $table->string('status', 20);
            $table->bigInteger('subtotal')->default(0);
            $table->bigInteger('total')->default(0);
            $table->foreignId('placed_by')->constrained('users');
            $table->dateTime('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->dateTime('approved_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users');
            $table->string('rejection_reason')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancellation_reason')->nullable();
            $table->dateTime('shipped_at')->nullable();
            $table->integer('version')->default(1);
            $table->timestamps();
            $table->index(['customer_id', 'status']);
            $table->index('status');
        });
        $this->check('orders', 'status', "status IN ('draft', 'pending_approval', 'approved', 'picking', 'packed', 'shipped', 'invoiced', 'cancelled', 'rejected')");
        $this->check('orders', 'subtotal', 'subtotal >= 0');
        $this->check('orders', 'total', 'total >= 0');

        Schema::create('order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained();
            $table->foreignId('product_id')->constrained();
            $table->integer('qty');
            $table->bigInteger('unit_price')->nullable();
            $table->bigInteger('line_total')->nullable();
            $table->unique(['order_id', 'product_id']);
        });
        $this->check('order_lines', 'qty', 'qty > 0');
        // The IS NOT NULLs matter: a CHECK that evaluates to NULL passes.
        $this->check('order_lines', 'price', '(unit_price IS NULL AND line_total IS NULL) OR (unit_price IS NOT NULL AND line_total IS NOT NULL AND unit_price >= 0 AND line_total = unit_price * qty)');

        Schema::create('pick_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained();
            $table->foreignId('warehouse_id')->constrained();
            $table->string('status', 20);
            $table->foreignId('assigned_to')->nullable()->constrained('users');
            $table->dateTime('created_at');
            $table->dateTime('voided_at')->nullable();
            $table->index(['warehouse_id', 'status']);
        });
        $this->check('pick_lists', 'status', "status IN ('open', 'picked', 'voided')");
        $this->check('pick_lists', 'voided', "(status = 'voided' AND voided_at IS NOT NULL) OR (status <> 'voided' AND voided_at IS NULL)");

        Schema::create('pick_list_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pick_list_id')->constrained();
            $table->foreignId('order_line_id')->unique()->constrained();
            $table->integer('qty_to_pick');
            $table->integer('qty_picked')->default(0);
            $table->foreignId('picked_by')->nullable()->constrained('users');
            $table->dateTime('picked_at')->nullable();
        });
        $this->check('pick_list_lines', 'qty_to_pick', 'qty_to_pick > 0');
        $this->check('pick_list_lines', 'qty_picked', 'qty_picked >= 0 AND qty_picked <= qty_to_pick');

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained();
            $table->string('number', 30)->unique();
            $table->bigInteger('amount');
            $table->dateTime('issued_at');
            $table->date('due_date');
            $table->dateTime('paid_at')->nullable();
            $table->foreignId('paid_recorded_by')->nullable()->constrained('users');
            $table->dateTime('voided_at')->nullable();
            $table->string('void_reason')->nullable();
            $table->index(['paid_at', 'voided_at', 'due_date']);
        });
        $this->check('invoices', 'amount', 'amount >= 0');
        $this->check('invoices', 'paid', '(paid_at IS NULL AND paid_recorded_by IS NULL) OR (paid_at IS NOT NULL AND paid_recorded_by IS NOT NULL)');
        $this->check('invoices', 'voided', '(voided_at IS NULL AND void_reason IS NULL) OR (voided_at IS NOT NULL AND void_reason IS NOT NULL)');
        $this->check('invoices', 'paid_or_voided', 'paid_at IS NULL OR voided_at IS NULL');
    }

    private function check(string $table, string $name, string $rule): void
    {
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_{$name}_check CHECK ({$rule})");
    }
};
