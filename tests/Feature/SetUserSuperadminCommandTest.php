<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SetUserSuperadminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_grants_the_superadmin_role(): void
    {
        $user = User::factory()->create(['email' => 'a@example.com']);

        $this->artisan('user:superadmin', ['email' => 'a@example.com'])->assertSuccessful();

        $this->assertTrue($user->fresh()->is_superadmin);
    }

    public function test_it_revokes_the_role_when_another_superadmin_exists(): void
    {
        User::factory()->create(['is_superadmin' => true]);
        $user = User::factory()->create(['email' => 'a@example.com', 'is_superadmin' => true]);

        $this->artisan('user:superadmin', ['email' => 'a@example.com', '--revoke' => true])->assertSuccessful();

        $this->assertFalse($user->fresh()->is_superadmin);
    }

    public function test_it_refuses_to_revoke_the_last_superadmin(): void
    {
        $user = User::factory()->create(['email' => 'a@example.com', 'is_superadmin' => true]);

        $this->artisan('user:superadmin', ['email' => 'a@example.com', '--revoke' => true])->assertFailed();

        $this->assertTrue($user->fresh()->is_superadmin);
    }

    public function test_it_fails_for_an_unknown_email(): void
    {
        $this->artisan('user:superadmin', ['email' => 'nobody@example.com'])->assertFailed();
    }
}
