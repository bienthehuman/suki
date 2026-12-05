<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The queued CSV import (slice 2D.5, test 11): the file's own name, why a run stopped,
 * and when it ran. Nullable columns only, so the previous release keeps running.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_runs', function (Blueprint $table) {
            $table->string('original_name')->nullable();
            $table->string('error', 500)->nullable(); // why a failed run stopped; row errors go in the report
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
        });
    }
};
