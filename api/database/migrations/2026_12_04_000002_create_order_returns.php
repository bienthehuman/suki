<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Returns of shipped goods (slice 2D.2, D14): warehouse staff record one, a sales manager
 * approves it (a `return` movement per line) or rejects it. New tables only, so the
 * previous release keeps running. Rolls forward only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_returns', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->foreignId('order_id')->index()->constrained('orders');
            $table->foreignId('warehouse_id')->index()->constrained('warehouses'); // the order's, where the goods come back to
            $table->string('status', 20);
            $table->string('reason'); // why the goods came back
            $table->string('rejection_reason')->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();
        });
        $this->check('order_returns', 'status', "status IN ('pending', 'approved', 'rejected')");
        // Decided exactly when it is no longer pending; a rejection, and only a rejection, has a reason.
        $this->check('order_returns', 'decided', "(status = 'pending' AND decided_at IS NULL AND decided_by IS NULL) OR (status <> 'pending' AND decided_at IS NOT NULL AND decided_by IS NOT NULL)");
        $this->check('order_returns', 'rejection', "(status = 'rejected' AND rejection_reason IS NOT NULL) OR (status <> 'rejected' AND rejection_reason IS NULL)");

        Schema::create('order_return_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_return_id')->constrained('order_returns');
            $table->foreignId('product_id')->constrained('products');
            $table->integer('qty');
            $table->unique(['order_return_id', 'product_id']);
        });
        $this->check('order_return_lines', 'qty', 'qty > 0');

        DB::table('number_sequences')->insert(['name' => 'return', 'period' => 'lock', 'next_value' => 1]);
    }

    private function check(string $table, string $name, string $rule): void
    {
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_{$name}_check CHECK ({$rule})");
    }
};
