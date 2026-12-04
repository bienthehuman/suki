<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * The demo data. Every part refuses to run outside local and demo, is the same on
 * every run and database, and only adds what is missing. No Faker: the production
 * image doesn't have it.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([DemoUserSeeder::class, DemoCatalogSeeder::class, DemoCustomerSeeder::class, DemoHistorySeeder::class, DemoTransferSeeder::class, DemoReturnSeeder::class]);
    }
}
