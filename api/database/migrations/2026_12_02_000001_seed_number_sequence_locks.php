<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/* One permanent row per sequence to lock, so creating a new year's row can't deadlock. Rolls forward only. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['order', 'invoice'] as $name) {
            DB::table('number_sequences')->insert(['name' => $name, 'period' => 'lock', 'next_value' => 1]);
        }
    }
};
