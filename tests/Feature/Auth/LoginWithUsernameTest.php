<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginWithUsernameTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_user_can_login_with_a_case_insensitive_username(): void
    {
        $user = User::factory()->create([
            'username' => 'admin_woodball',
            'email' => null,
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $user->assignRole('admin_koni');

        $this->post(route('login'), [
            'username' => 'ADMIN_WOODBALL',
            'password' => 'password',
        ])->assertRedirect();

        $this->assertAuthenticatedAs($user);
    }

    public function test_existing_user_can_still_login_with_email(): void
    {
        $user = User::factory()->create([
            'email' => 'old-login@example.test',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $user->assignRole('admin_koni');

        $this->post(route('login'), [
            'username' => 'old-login@example.test',
            'password' => 'password',
        ])->assertRedirect();

        $this->assertAuthenticatedAs($user);
    }
}
