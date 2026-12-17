<?php

namespace Tests\Feature;

use App\Models\InformasiBeranda;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class InformasiBerandaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin_koni', 'staff_koni', 'ketua_koni', 'admin_cabor'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    public function test_staff_can_publish_a_weekly_fitness_schedule_on_the_homepage(): void
    {
        $staff = $this->userWithRole('staff_koni');
        $startDate = now()->toDateString();

        $this->actingAs($staff)
            ->get(route('staff.informasi-beranda.index'))
            ->assertOk()
            ->assertSee('Informasi beranda KONI');

        $this->actingAs($staff)
            ->post(route('staff.informasi-beranda.store'), [
                'jenis' => InformasiBeranda::TYPE_JADWAL_LATIHAN,
                'judul' => 'Latihan kebugaran pagi',
                'lokasi' => 'Saroga 1',
                'tanggal_mulai' => $startDate,
                'hari_latihan' => ['senin', 'rabu', 'jumat'],
                'waktu_mulai' => '06:00',
                'waktu_selesai' => '07:30',
                'is_published' => '1',
            ])
            ->assertRedirect(route('staff.informasi-beranda.index'));

        $schedule = InformasiBeranda::query()->where('judul', 'Latihan kebugaran pagi')->firstOrFail();
        $this->assertSame(now()->addDays(6)->toDateString(), $schedule->tanggal_selesai->toDateString());
        $this->assertSame(['senin', 'rabu', 'jumat'], $schedule->hari_latihan);
        $this->assertDatabaseHas('informasi_berandas', [
            'id' => $schedule->id,
            'is_published' => true,
        ]);

        $this->get(route('public.home'))
            ->assertOk()
            ->assertSee('Latihan kebugaran pagi')
            ->assertSee('Saroga 1')
            ->assertSee('06:00–07:30');
    }

    public function test_admin_can_publish_a_monthly_venue_booking_on_the_homepage(): void
    {
        $admin = $this->userWithRole('admin_koni');
        $startDate = now()->toDateString();
        $endDate = now()->addMonthNoOverflow()->toDateString();

        $this->actingAs($admin)
            ->post(route('admin.informasi-beranda.store'), [
                'jenis' => InformasiBeranda::TYPE_PEMINJAMAN_TEMPAT,
                'judul' => 'Latihan gabungan cabang olahraga',
                'lokasi' => 'GOR KONI Klaten',
                'tanggal_mulai' => $startDate,
                'tanggal_selesai' => $endDate,
                'deskripsi' => 'Penggunaan fasilitas selama masa peminjaman.',
                'is_published' => '1',
            ])
            ->assertRedirect(route('admin.informasi-beranda.index'));

        $booking = InformasiBeranda::query()->where('judul', 'Latihan gabungan cabang olahraga')->firstOrFail();
        $this->assertDatabaseHas('informasi_berandas', [
            'id' => $booking->id,
            'jenis' => InformasiBeranda::TYPE_PEMINJAMAN_TEMPAT,
            'lokasi' => 'GOR KONI Klaten',
        ]);

        $this->get(route('public.home'))
            ->assertOk()
            ->assertSee('Latihan gabungan cabang olahraga')
            ->assertSee('GOR KONI Klaten');
    }

    public function test_monthly_booking_longer_than_one_month_is_rejected(): void
    {
        $staff = $this->userWithRole('staff_koni');

        $this->actingAs($staff)
            ->from(route('staff.informasi-beranda.create', ['jenis' => InformasiBeranda::TYPE_PEMINJAMAN_TEMPAT]))
            ->post(route('staff.informasi-beranda.store'), [
                'jenis' => InformasiBeranda::TYPE_PEMINJAMAN_TEMPAT,
                'judul' => 'Peminjaman terlalu lama',
                'lokasi' => 'GOR KONI',
                'tanggal_mulai' => now()->toDateString(),
                'tanggal_selesai' => now()->addMonthNoOverflow()->addDay()->toDateString(),
                'is_published' => '1',
            ])
            ->assertSessionHasErrors([
                'tanggal_selesai' => 'Peminjaman tempat maksimal berlangsung satu bulan.',
            ]);

        $this->assertDatabaseMissing('informasi_berandas', [
            'judul' => 'Peminjaman terlalu lama',
        ]);
    }

    public function test_non_staff_and_non_admin_master_cannot_manage_home_information(): void
    {
        $user = $this->userWithRole('admin_cabor');

        $this->actingAs($user)
            ->get(route('admin.informasi-beranda.index'))
            ->assertForbidden();
    }

    public function test_unpublished_information_is_hidden_from_public_homepage(): void
    {
        InformasiBeranda::create([
            'jenis' => InformasiBeranda::TYPE_PEMINJAMAN_TEMPAT,
            'judul' => 'Informasi internal yang tidak dipublikasikan',
            'lokasi' => 'GOR KONI',
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_selesai' => now()->addDays(10)->toDateString(),
            'is_published' => false,
        ]);

        $this->get(route('public.home'))
            ->assertOk()
            ->assertDontSee('Informasi internal yang tidak dipublikasikan');
    }

    public function test_staff_can_update_and_delete_home_information(): void
    {
        $staff = $this->userWithRole('staff_koni');
        $booking = InformasiBeranda::create([
            'jenis' => InformasiBeranda::TYPE_PEMINJAMAN_TEMPAT,
            'judul' => 'Peminjaman lama',
            'lokasi' => 'GOR KONI',
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_selesai' => now()->addDays(10)->toDateString(),
            'is_published' => true,
        ]);

        $this->actingAs($staff)
            ->put(route('staff.informasi-beranda.update', $booking), [
                'judul' => 'Peminjaman diperbarui',
                'lokasi' => 'GOR KONI Utama',
                'tanggal_mulai' => now()->toDateString(),
                'tanggal_selesai' => now()->addDays(10)->toDateString(),
            ])
            ->assertRedirect(route('staff.informasi-beranda.index'));

        $this->assertDatabaseHas('informasi_berandas', [
            'id' => $booking->id,
            'judul' => 'Peminjaman diperbarui',
            'is_published' => false,
        ]);

        $this->actingAs($staff)
            ->delete(route('staff.informasi-beranda.destroy', $booking))
            ->assertRedirect(route('staff.informasi-beranda.index'));

        $this->assertDatabaseMissing('informasi_berandas', ['id' => $booking->id]);
    }

    public function test_public_homepage_escapes_information_entered_by_staff(): void
    {
        InformasiBeranda::create([
            'jenis' => InformasiBeranda::TYPE_PEMINJAMAN_TEMPAT,
            'judul' => '<script>alert(1)</script>',
            'lokasi' => 'GOR KONI',
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_selesai' => now()->addDays(10)->toDateString(),
            'is_published' => true,
        ]);

        $this->get(route('public.home'))
            ->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }
}
