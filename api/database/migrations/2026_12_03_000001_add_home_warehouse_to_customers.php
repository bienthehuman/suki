<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Each customer's home warehouse (D19). Added empty and then filled with the first
 * warehouse, so the previous release keeps working while it runs: until a customer
 * has one, its orders go to the first active warehouse, as before. Rolls forward only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', fn (Blueprint $table) => $table->foreignId('warehouse_id')->nullable()->constrained('warehouses'));

        $first = DB::table('warehouses')->orderBy('id')->value('id');

        if ($first !== null) {
            DB::table('customers')->whereNull('warehouse_id')->update(['warehouse_id' => $first]);
        }
    }
};
