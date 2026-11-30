<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/* Catalog, price lists, warehouses and the stock ledger. See docs/DATA_MODEL.md. Rolls forward only. */
return new class extends Migration
{
    public function up(): void
    {

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 50)->unique();
            $table->string('barcode', 50)->unique(); // required: SQL Server allows only one NULL in a unique column
            $table->string('name');
            $table->string('unit', 20);
            $table->bigInteger('base_price');
            $table->integer('reorder_point')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        $this->check('products', 'base_price', 'base_price >= 0');
        $this->check('products', 'reorder_point', 'reorder_point >= 0');

        Schema::create('price_lists', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('price_list_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('price_list_id')->constrained();
            $table->foreignId('product_id')->constrained();
            $table->integer('min_qty')->default(1);
            $table->bigInteger('unit_price');
            $table->timestamps();
            $table->unique(['price_list_id', 'product_id', 'min_qty']);
        });
        $this->check('price_list_items', 'min_qty', 'min_qty >= 1');
        $this->check('price_list_items', 'unit_price', 'unit_price >= 0');

        Schema::table('customers', function (Blueprint $table) {
            $table->foreignId('price_list_id')->nullable()->constrained();
        });

        // Warehouse users belong to a warehouse. Users from before this migration get MAIN.
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('warehouse_id')->nullable()->constrained();
        });
        if (DB::table('users')->where('role', 'warehouse')->exists()) {
            $main = DB::table('warehouses')->insertGetId(['code' => 'MAIN', 'name' => 'Main warehouse', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('users')->where('role', 'warehouse')->update(['warehouse_id' => $main]);
        }
        $this->check('users', 'warehouse', "(role = 'warehouse' AND warehouse_id IS NOT NULL) OR (role <> 'warehouse' AND warehouse_id IS NULL)");

        Schema::create('stock_levels', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained();
            $table->foreignId('warehouse_id')->constrained();
            $table->integer('on_hand')->default(0);
            $table->integer('reserved')->default(0);
            $table->primary(['product_id', 'warehouse_id']);
        });
        $this->check('stock_levels', 'quantities', 'on_hand >= 0 AND reserved >= 0 AND reserved <= on_hand');

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('warehouse_id')->constrained();
            $table->integer('qty');
            $table->string('type', 20);
            $table->string('reason')->nullable();
            $table->string('reference_type', 50)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->foreignId('reverses_movement_id')->nullable()->constrained('stock_movements');
            $table->foreignId('created_by')->constrained('users');
            $table->dateTime('created_at');
            $table->index(['product_id', 'warehouse_id']);
            $table->index(['reference_type', 'reference_id']);
        });
        $this->check('stock_movements', 'type', "type IN ('receipt', 'shipment', 'return', 'adjustment', 'count')");
        $this->check('stock_movements', 'qty', 'qty <> 0');
        $this->check('stock_movements', 'sign', "(type NOT IN ('receipt', 'return') OR qty >= 0) AND (type <> 'shipment' OR qty <= 0)");
        $this->check('stock_movements', 'reversal', "reverses_movement_id IS NULL OR type = 'adjustment'");
    }

    private function check(string $table, string $name, string $rule): void
    {
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_{$name}_check CHECK ({$rule})");
    }
};
