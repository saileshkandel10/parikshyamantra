<?php

namespace Tests;

use App\Domain\Identity\Roles;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function seedRoles(): void
    {
        (new RolePermissionSeeder)->run();
    }

    /** Create a verified, active user with the given roles (default Student). */
    protected function makeUser(string ...$roles): User
    {
        $this->seedRoles();

        return User::factory()->withRoles(...($roles ?: [Roles::STUDENT]))->create();
    }
}
