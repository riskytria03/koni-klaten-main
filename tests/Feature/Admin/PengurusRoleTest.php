<?php

namespace Tests\Feature\Admin;

use App\Models\CabangOlahraga;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PengurusRoleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    private function cabor(string $name): CabangOlahraga
    {
        return CabangOlahraga::create([
            'nama' => $name,
            'status' => 'aktif',
        ]);
    }

    private function adminKoni(): User
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin_koni');

        return $admin;
    }

    public function test_admin_can_create_pengurus_account_with_username_and_cabor_scope(): void
    {
        $cabor = $this->cabor('Woodball');

        $this->actingAs($this->adminKoni())
            ->post(route('admin.pengguna.store'), [
                'name' => 'Pengurus Woodball',
                'username' => 'ADMIN_WOODBALL',
                'email' => 'pengurus-woodball@example.test',
                'password' => 'Password123!',
                'password_confirmation' => 'Password123!',
                'role' => 'pengurus',
                'cabang_olahraga_id' => $cabor->id,
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.pengguna.index'));

        $user = User::query()->where('email', 'pengurus-woodball@example.test')->firstOrFail();

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'username' => 'admin_woodball',
            'cabang_olahraga_id' => $cabor->id,
        ]);
        $this->assertTrue($user->hasRole('pengurus'));
    }

    public function test_pengurus_account_requires_an_active_cabor_assignment(): void
    {
        $this->actingAs($this->adminKoni())
            ->from(route('admin.pengguna.create'))
            ->post(route('admin.pengguna.store'), [
                'name' => 'Pengurus Tanpa Cabor',
                'username' => 'pengurus_tanpa_cabor',
                'email' => 'pengurus-tanpa-cabor@example.test',
                'password' => 'Password123!',
                'password_confirmation' => 'Password123!',
                'role' => 'pengurus',
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.pengguna.create'))
            ->assertSessionHasErrors('cabang_olahraga_id');

        $this->assertDatabaseMissing('users', [
            'username' => 'pengurus_tanpa_cabor',
        ]);
    }

    public function test_admin_rejects_a_username_that_differs_only_by_case(): void
    {
        User::factory()->create(['username' => 'admin_woodball']);

        $this->actingAs($this->adminKoni())
            ->from(route('admin.pengguna.create'))
            ->post(route('admin.pengguna.store'), [
                'name' => 'Duplikat',
                'username' => 'ADMIN_WOODBALL',
                'email' => 'duplikat@example.test',
                'password' => 'Password123!',
                'password_confirmation' => 'Password123!',
                'role' => 'staff_koni',
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.pengguna.create'))
            ->assertSessionHasErrors('username');

        $this->assertDatabaseMissing('users', [
            'email' => 'duplikat@example.test',
        ]);
    }

    public function test_pengurus_has_admin_cabor_access_without_cross_cabor_data(): void
    {
        $cabor = $this->cabor('Woodball');
        $otherCabor = $this->cabor('Panahan');
        $user = User::factory()->create([
            'cabang_olahraga_id' => $cabor->id,
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $user->assignRole('pengurus');

        $cabor->pengurus()->create([
            'nama_lengkap' => 'Pengurus Milik Sendiri',
            'jabatan' => 'Sekretaris',
            'urutan' => 1,
            'status' => 'aktif',
        ]);
        $otherPengurus = $otherCabor->pengurus()->create([
            'nama_lengkap' => 'Pengurus Cabor Lain',
            'jabatan' => 'Bendahara',
            'urutan' => 1,
            'status' => 'aktif',
        ]);

        $this->actingAs($user)
            ->get(route('dashboard.admin-cabor'))
            ->assertOk();

        $this->get(route('cabor.pengurus.index'))
            ->assertOk()
            ->assertSeeText('Pengurus Milik Sendiri')
            ->assertDontSeeText('Pengurus Cabor Lain');

        $this->get(route('cabor.pengurus.edit', $otherPengurus))
            ->assertNotFound();
    }
}
