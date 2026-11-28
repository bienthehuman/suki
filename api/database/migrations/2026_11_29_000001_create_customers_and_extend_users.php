<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// customers.price_list_id arrives with price lists in slice 1.1.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->bigInteger('credit_limit')->default(0);
            $table->integer('payment_terms_days')->default(30);
            $table->foreignId('sales_rep_id')->nullable()->constrained('users');
            $table->boolean('is_on_hold')->default(false);
            $table->string('hold_reason')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20);
            $table->foreignId('customer_id')->nullable()->constrained('customers');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();
        });

        DB::statement('ALTER TABLE customers ADD CONSTRAINT customers_credit_limit_check CHECK (credit_limit >= 0)');
        DB::statement('ALTER TABLE customers ADD CONSTRAINT customers_payment_terms_check CHECK (payment_terms_days >= 0)');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('admin', 'sales_manager', 'sales_rep', 'warehouse', 'customer'))");
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_customer_check CHECK ((role = 'customer' AND customer_id IS NOT NULL) OR (role <> 'customer' AND customer_id IS NULL))");
    }

    // No down(): the project rolls forward (`make fresh` in development).
};
