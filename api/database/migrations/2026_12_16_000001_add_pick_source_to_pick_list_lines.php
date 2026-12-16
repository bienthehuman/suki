<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * How each line's last pick was scanned (S4): camera, wedge or manual. Nullable, so the
 * previous release keeps working while it runs, and lines picked before it stay empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pick_list_lines', fn (Blueprint $table) => $table->string('pick_source', 10)->nullable());

        DB::statement("ALTER TABLE pick_list_lines ADD CONSTRAINT pick_list_lines_pick_source_check CHECK (pick_source IS NULL OR pick_source IN ('camera', 'wedge', 'manual'))");
    }
};
