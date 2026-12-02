<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Stock transfers between warehouses (slice 1.10, docs/DATA_MODEL.md). The previous
 * release never writes the new movement types, so widening the CHECKs is safe while
 * it runs. Rolls forward only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->foreignId('from_warehouse_id')->index()->constrained('warehouses');
            $table->foreignId('to_warehouse_id')->index()->constrained('warehouses');
            $table->string('status', 20);
            $table->string('reason')->nullable(); // why it was cancelled
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('shipped_by')->nullable()->constrained('users');
            $table->dateTime('shipped_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users');
            $table->dateTime('received_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->dateTime('cancelled_at')->nullable();
            $table->timestamps();
        });
        $this->check('stock_transfers', 'status', "status IN ('open', 'in_transit', 'received', 'cancelled')");
        $this->check('stock_transfers', 'warehouses', 'from_warehouse_id <> to_warehouse_id');
        // Each stage's time is set exactly when the transfer has reached it.
        $this->check('stock_transfers', 'stages', "((shipped_at IS NULL AND status NOT IN ('in_transit', 'received')) OR (shipped_at IS NOT NULL AND status IN ('in_transit', 'received')))"
            ." AND ((received_at IS NULL AND status <> 'received') OR (received_at IS NOT NULL AND status = 'received'))"
            ." AND ((cancelled_at IS NULL AND status <> 'cancelled') OR (cancelled_at IS NOT NULL AND status = 'cancelled'))");

        Schema::create('stock_transfer_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_transfer_id')->constrained('stock_transfers');
            $table->foreignId('product_id')->constrained('products');
            $table->integer('qty');
            $table->integer('qty_received')->nullable();
            $table->string('lost_reason')->nullable();
            $table->unique(['stock_transfer_id', 'product_id']);
        });
        $this->check('stock_transfer_lines', 'qty', 'qty > 0');
        $this->check('stock_transfer_lines', 'received', 'qty_received IS NULL OR (qty_received >= 0 AND qty_received <= qty)');
        // A shortfall needs a reason, and only a shortfall has one (D24).
        $this->check('stock_transfer_lines', 'lost', '(lost_reason IS NULL AND (qty_received IS NULL OR qty_received = qty)) OR (lost_reason IS NOT NULL AND qty_received IS NOT NULL AND qty_received < qty)');

        foreach (['type', 'sign'] as $name) {
            DB::statement("ALTER TABLE stock_movements DROP CONSTRAINT stock_movements_{$name}_check");
        }
        $this->check('stock_movements', 'type', "type IN ('receipt', 'shipment', 'return', 'adjustment', 'count', 'transfer_out', 'transfer_in')");
        $this->check('stock_movements', 'sign', "(type NOT IN ('receipt', 'return', 'transfer_in') OR qty >= 0) AND (type NOT IN ('shipment', 'transfer_out') OR qty <= 0)");

        DB::table('number_sequences')->insert(['name' => 'transfer', 'period' => 'lock', 'next_value' => 1]);
    }

    private function check(string $table, string $name, string $rule): void
    {
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_{$name}_check CHECK ({$rule})");
    }
};
