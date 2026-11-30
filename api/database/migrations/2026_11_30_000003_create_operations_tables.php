<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/* Numbering, idempotency and imports. See docs/DATA_MODEL.md. Rolls forward only. */
return new class extends Migration
{
    public function up(): void
    {

        Schema::create('number_sequences', function (Blueprint $table) {
            $table->string('name', 30);
            $table->string('period', 10);
            $table->bigInteger('next_value')->default(1);
            $table->primary(['name', 'period']);
        });
        $this->check('number_sequences', 'next_value', 'next_value >= 1');

        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained();
            $table->string('idempotency_key', 100); // not `key`, a reserved word
            $table->string('method', 10);
            $table->string('path');
            $table->string('request_hash', 64);
            $table->integer('response_status')->nullable();
            $table->json('response_body')->nullable();
            $table->dateTime('created_at')->index();
            $table->primary(['user_id', 'idempotency_key']);
        });

        Schema::create('import_runs', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30);
            $table->string('file_path');
            $table->string('status', 20);
            $table->integer('total_rows')->default(0);
            $table->integer('imported_rows')->default(0);
            $table->integer('failed_rows')->default(0);
            $table->string('error_report_path')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });
        $this->check('import_runs', 'status', "status IN ('pending', 'running', 'completed', 'failed')");
        $this->check('import_runs', 'rows', 'imported_rows >= 0 AND failed_rows >= 0 AND imported_rows + failed_rows <= total_rows');
    }

    private function check(string $table, string $name, string $rule): void
    {
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_{$name}_check CHECK ({$rule})");
    }
};
