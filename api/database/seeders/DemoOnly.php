<?php

declare(strict_types=1);

namespace Database\Seeders;

use RuntimeException;

trait DemoOnly
{
    private function demoPassword(): string
    {
        $password = config('app.demo_password');

        if (! app()->environment('local', 'demo') || ! is_string($password) || $password === '') {
            throw new RuntimeException('Demo data is only seeded when APP_ENV is local or demo and DEMO_PASSWORD is set.');
        }

        return $password;
    }
}
