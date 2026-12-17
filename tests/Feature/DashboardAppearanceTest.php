<?php

namespace Tests\Feature;

use App\Models\DashboardSetting;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DashboardAppearanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('public');
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    private function fakeImage(string $filename): UploadedFile
    {
        $image = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
            true,
        );

        if ($image === false) {
            throw new \RuntimeException('The embedded PNG fixture could not be decoded.');
        }

        return UploadedFile::fake()->createWithContent($filename, $image);
    }

    public function test_admin_can_upload_dashboard_backdrop_and_change_display_settings(): void
    {
        $admin = $this->userWithRole('admin_koni');

        $this->actingAs($admin)->put(route('admin.dashboard-appearance.update'), [
            'backdrop' => $this->fakeImage('dashboard.png'),
            'overlay_opacity' => 65,
            'background_position' => 'top',
        ])->assertRedirect(route('admin.dashboard-appearance.edit'));

        $settings = DashboardSetting::query()->firstOrFail();
        $this->assertNotNull($settings->backdrop_path);
        $this->assertSame(65, $settings->overlay_opacity);
        $this->assertSame('top', $settings->background_position);
        Storage::disk('public')->assertExists($settings->backdrop_path);

        $this->actingAs($admin)->get(route('dashboard.admin-koni'))
            ->assertOk()
            ->assertSee('dashboard-backdrops/', false);
    }

    public function test_admin_can_remove_dashboard_backdrop(): void
    {
        $admin = $this->userWithRole('admin_koni');
        $settings = DashboardSetting::current();
        $path = $this->fakeImage('old.png')->store('dashboard-backdrops', 'public');
        $settings->update(['backdrop_path' => $path]);

        $this->actingAs($admin)->put(route('admin.dashboard-appearance.update'), [
            'overlay_opacity' => 55,
            'background_position' => 'center',
            'remove_backdrop' => 1,
        ])->assertRedirect(route('admin.dashboard-appearance.edit'));

        $this->assertNull($settings->fresh()->backdrop_path);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_admin_can_set_different_backgrounds_for_multiple_dashboards(): void
    {
        $admin = $this->userWithRole('admin_koni');
        $staff = $this->userWithRole('staff_koni');
        $sekretaris = $this->userWithRole('sekretaris_koni');

        $this->actingAs($admin)->get(route('admin.dashboard-appearance.edit'))
            ->assertOk()
            ->assertSeeText('Latar setiap dashboard')
            ->assertSee('dashboard_backdrops[staff_koni]', false)
            ->assertSee('dashboard_backdrops[atlet_pelatih]', false)
            ->assertSee('/images/dashboard-sports-backdrop.svg', false);

        $this->actingAs($admin)->put(route('admin.dashboard-appearance.update'), [
            'dashboard_backdrops' => [
                'staff_koni' => $this->fakeImage('staff.png'),
                'sekretaris_koni' => $this->fakeImage('sekretaris.png'),
            ],
            'overlay_opacity' => 60,
            'background_position' => 'center',
        ])->assertRedirect(route('admin.dashboard-appearance.edit'));

        $settings = DashboardSetting::query()->firstOrFail();
        $staffBackdrop = $settings->dashboard_backdrops['staff_koni'];
        $sekretarisBackdrop = $settings->dashboard_backdrops['sekretaris_koni'];

        Storage::disk('public')->assertExists($staffBackdrop);
        Storage::disk('public')->assertExists($sekretarisBackdrop);
        $this->assertNotSame($staffBackdrop, $sekretarisBackdrop);

        $this->actingAs($staff)->get(route('dashboard.staff-koni'))
            ->assertOk()
            ->assertSee('/storage/'.$staffBackdrop, false);

        $this->actingAs($sekretaris)->get(route('dashboard.sekretaris-koni'))
            ->assertOk()
            ->assertSee('/storage/'.$sekretarisBackdrop, false);

        $this->actingAs($admin)->put(route('admin.dashboard-appearance.update'), [
            'remove_dashboard_backdrops' => ['staff_koni' => 1],
            'overlay_opacity' => 60,
            'background_position' => 'center',
        ])->assertRedirect(route('admin.dashboard-appearance.edit'));

        $settings->refresh();
        $this->assertNull($settings->backdropPathFor('staff_koni'));
        Storage::disk('public')->assertMissing($staffBackdrop);
        Storage::disk('public')->assertExists($sekretarisBackdrop);

        $this->actingAs($staff)->get(route('dashboard.staff-koni'))
            ->assertOk()
            ->assertSee('/images/dashboard-sports-backdrop.svg', false);
    }

    public function test_admin_cannot_upload_a_non_image_as_dashboard_background(): void
    {
        $admin = $this->userWithRole('admin_koni');

        $this->actingAs($admin)->put(route('admin.dashboard-appearance.update'), [
            'dashboard_backdrops' => [
                'staff_koni' => UploadedFile::fake()->create('not-an-image.txt', 10, 'text/plain'),
            ],
            'overlay_opacity' => 60,
            'background_position' => 'center',
        ])->assertSessionHasErrors('dashboard_backdrops.staff_koni');
    }

    public function test_non_admin_cannot_change_dashboard_backdrop(): void
    {
        $staff = $this->userWithRole('staff_koni');

        $this->actingAs($staff)->get(route('admin.dashboard-appearance.edit'))->assertForbidden();
    }
}
