<?php

declare(strict_types=1);

namespace App\Providers;

use App\Auth\Permission;
use App\Models\User;
use App\Reports\MySqlReportQueries;
use App\Reports\PostgresReportQueries;
use App\Reports\ReportQueries;
use App\Reports\SqlServerReportQueries;
use App\Support\Database\DatabaseRoles;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Report SQL is written per dialect (ADR 0006). MariaDB shares MySQL's.
        $this->app->bind(ReportQueries::class, function (): ReportQueries {
            $driver = config()->string('database.connections.'.config()->string('database.app_connection').'.driver');

            return match ($driver) {
                'mysql', 'mariadb' => new MySqlReportQueries,
                'pgsql' => new PostgresReportQueries,
                'sqlsrv' => new SqlServerReportQueries,
                default => throw new \LogicException("No report SQL for {$driver}."),
            };
        });
    }

    public function boot(): void
    {
        // Build URLs from APP_URL, never from the request: the Host header is
        // client-controlled, and behind Codespaces' proxy it says localhost.
        $url = config()->string('app.url');
        URL::useOrigin($url);
        URL::forceScheme(str_starts_with($url, 'https://') ? 'https' : 'http');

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

        // Proof of life for the worker container's health check (compose.prod.yaml): the
        // worker loops every few seconds while idle, and stops looping when stuck.
        Queue::looping(function (): void {
            @touch('/tmp/worker-heartbeat');
        });

        // The API reference at /docs/api is public, in every environment.
        Gate::define('viewApiDocs', fn (?object $user = null): bool => true);

        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (User $user): bool => $user->hasPermission($permission));
        }

        // Login and token minting share one budget per email and IP.
        RateLimiter::for('login', function (Request $request): Limit {
            $email = $request->input('email');

            return Limit::perMinute(5)->by(Str::lower(trim(is_string($email) ? $email : '')).'|'.$request->ip());
        });

        // Device tokens die after 30 days without use.
        Sanctum::authenticateAccessTokensUsing(
            fn (PersonalAccessToken $token, bool $valid): bool => $valid
                && ($token->last_used_at ?? $token->created_at)?->isAfter(now()->subDays(30)) === true,
        );
    }
}
