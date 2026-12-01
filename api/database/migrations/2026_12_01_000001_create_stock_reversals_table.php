<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/* Rolls forward only. See docs/DATA_MODEL.md. */
return new class extends Migration
{
    public function up(): void
    {
        // One row per reversed movement: the primary key makes a second reversal impossible.
        // A nullable unique column on stock_movements would not be portable.
        Schema::create('stock_reversals', function (Blueprint $table) {
            $table->foreignId('movement_id')->primary()->constrained('stock_movements');
            $table->foreignId('reversal_id')->unique()->constrained('stock_movements');
        });

        // Row lock that serialises creating products and warehouses (EnsureStockLevels).
        DB::table('number_sequences')->insert(['name' => 'catalog', 'period' => 'lock', 'next_value' => 1]);
    }
};
