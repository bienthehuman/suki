<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Database\DatabaseRoles;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Migrations run as the owner role. Afterwards, (re)grant the app role,
        // since migrate:fresh recreates tables and some dialects drop their grants.
        Event::listen(MigrationsEnded::class, function (): void {
            if (DB::getDefaultConnection() === 'owner') {
                $this->app->make(DatabaseRoles::class)->applyGrants();
            }
        });

        // /up fails (500) when the database can't be reached.
        Event::listen(DiagnosingHealth::class, function (): void {
            DB::select('select 1 as ok');
        });

        // The API reference at /docs/api is public, in every environment.
        Gate::define('viewApiDocs', fn (?object $user = null): bool => true);
    }
}
