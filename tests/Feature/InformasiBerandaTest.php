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
        $this->travelTo(now()->setDate(2026, 4, 13)->startOfDay());
        $staff = $this->userWithRole('staff_koni');
        $this->actingAs($staff)
            ->get(route('staff.informasi-beranda.index'))
            ->assertOk()
            ->assertSee('Informasi beranda KONI');

        $this->actingAs($staff)
            ->get(route('staff.informasi-beranda.create', ['jenis' => InformasiBeranda::TYPE_JADWAL_LATIHAN]))
            ->assertOk()
            ->assertSee('Nama pengguna / kelompok')
            ->assertSee('<input id="lokasi" name="lokasi"', false)
            ->assertDontSee('name="tanggal_mulai"', false)
            ->assertDontSee('name="tanggal_selesai"', false);

        $this->actingAs($staff)
            ->post(route('staff.informasi-beranda.store'), [
                'jenis' => InformasiBeranda::TYPE_JADWAL_LATIHAN,
                'judul' => 'Latihan kebugaran pagi',
                'lokasi' => 'Lapangan Atletik Klaten',
                'hari_latihan' => ['senin', 'rabu', 'jumat'],
                'waktu_mulai' => '06:00',
                'waktu_selesai' => '07:30',
                'is_published' => '1',
            ])
            ->assertRedirect(route('staff.informasi-beranda.index'))
            ->assertSessionHasNoErrors();

        $schedule = InformasiBeranda::query()->where('judul', 'Latihan kebugaran pagi')->firstOrFail();
        $this->assertSame(['senin', 'rabu', 'jumat'], $schedule->hari_latihan);
        $this->assertDatabaseHas('informasi_berandas', [
            'id' => $schedule->id,
            'is_published' => true,
        ]);

        $this->get(route('public.home'))
            ->assertOk()
            ->assertSee('aria-label="Jadwal latihan mingguan - Lapangan Atletik Klaten"', false)
            ->assertSee('Latihan kebugaran pagi')
            ->assertSee('Lapangan Atletik Klaten')
            ->assertSeeInOrder(['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'])
            ->assertSee('06:00–07:30')
            ->assertDontSee('13 Apr')
            ->assertDontSee('19 Apr');

        $this->travel(2)->years();
        $this->get(route('public.home'))->assertOk()->assertSee('Latihan kebugaran pagi');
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

    public function test_weekly_schedule_table_includes_old_published_schedules_and_excludes_drafts(): void
    {
        $this->travelTo(now()->setDate(2026, 4, 13)->startOfDay());

        foreach ([
            ['judul' => 'Latihan aktif', 'tanggal_mulai' => '2026-04-13', 'tanggal_selesai' => '2026-04-19', 'is_published' => true],
            ['judul' => 'Latihan kedaluwarsa', 'tanggal_mulai' => '2026-04-06', 'tanggal_selesai' => '2026-04-12', 'is_published' => true],
            ['judul' => 'Latihan draft', 'tanggal_mulai' => '2026-04-13', 'tanggal_selesai' => '2026-04-19', 'is_published' => false],
        ] as $schedule) {
            InformasiBeranda::create($schedule + [
                'jenis' => InformasiBeranda::TYPE_JADWAL_LATIHAN,
                'lokasi' => 'Saroga',
                'hari_latihan' => ['senin'],
                'waktu_mulai' => '06:00',
                'waktu_selesai' => '07:30',
            ]);
        }

        $this->get(route('public.home'))
            ->assertOk()
            ->assertSee('Latihan aktif')
            ->assertSee('Latihan kedaluwarsa')
            ->assertDontSee('Latihan draft');
    }

    public function test_admin_can_edit_and_hide_a_weekly_schedule_without_dates(): void
    {
        $admin = $this->userWithRole('admin_koni');
        $schedule = InformasiBeranda::create([
            'jenis' => InformasiBeranda::TYPE_JADWAL_LATIHAN,
            'judul' => 'Jadwal lama',
            'lokasi' => 'Saroga 1',
            'tanggal_mulai' => '2025-01-01',
            'tanggal_selesai' => '2025-01-07',
            'hari_latihan' => ['senin'],
            'waktu_mulai' => '06:00',
            'waktu_selesai' => '07:30',
            'is_published' => true,
        ]);

        $this->actingAs($admin)->get(route('admin.informasi-beranda.edit', $schedule))
            ->assertOk()
            ->assertDontSee('name="tanggal_mulai"', false)
            ->assertDontSee('name="tanggal_selesai"', false);
        $this->actingAs($admin)->put(route('admin.informasi-beranda.update', $schedule), [
            'judul' => 'Jadwal diperbarui',
            'lokasi' => 'Lapangan Tenis',
            'hari_latihan' => ['selasa'],
            'waktu_mulai' => '08:00',
            'waktu_selesai' => '09:00',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $schedule->refresh();
        $this->assertSame('Lapangan Tenis', $schedule->lokasi);
        $this->assertSame('2025-01-01', $schedule->tanggal_mulai->toDateString());
        $this->assertSame('2025-01-07', $schedule->tanggal_selesai->toDateString());
        $this->assertFalse($schedule->is_published);
        $this->get(route('public.home'))->assertOk()->assertDontSee('Jadwal diperbarui');

        $this->actingAs($admin)->put(route('admin.informasi-beranda.update', $schedule), [
            'judul' => 'Jadwal diperbarui',
            'lokasi' => 'Lapangan Tenis',
            'hari_latihan' => ['selasa'],
            'waktu_mulai' => '08:00',
            'waktu_selesai' => '09:00',
            'is_published' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->get(route('public.home'))->assertOk()->assertSee('Jadwal diperbarui')->assertSee('Selasa')->assertSee('08:00–09:00');
    }

    public function test_all_published_weekly_schedules_are_shown(): void
    {
        for ($number = 1; $number <= 7; $number++) {
            InformasiBeranda::create([
                'jenis' => InformasiBeranda::TYPE_JADWAL_LATIHAN,
                'judul' => 'Jadwal nomor '.$number,
                'lokasi' => 'Saroga 1',
                'tanggal_mulai' => '2025-01-01',
                'tanggal_selesai' => '2025-01-07',
                'hari_latihan' => ['senin'],
                'waktu_mulai' => '06:00',
                'waktu_selesai' => '07:30',
                'is_published' => true,
            ]);
        }

        $this->get(route('public.home'))->assertOk()->assertSee('Jadwal nomor 7');
    }

    public function test_weekly_schedule_groups_each_location_and_places_users_in_the_correct_day_and_time_cells(): void
    {
        $schedules = [
            ['lokasi' => 'GOR Selatan', 'judul' => 'Tim A', 'hari_latihan' => ['senin', 'rabu'], 'waktu_mulai' => '06:00', 'waktu_selesai' => '07:30'],
            ['lokasi' => 'GOR Selatan', 'judul' => 'Tim B', 'hari_latihan' => ['senin'], 'waktu_mulai' => '06:00', 'waktu_selesai' => '07:30'],
            ['lokasi' => 'GOR Selatan', 'judul' => 'Tim C', 'hari_latihan' => ['selasa'], 'waktu_mulai' => '08:00', 'waktu_selesai' => '09:00'],
            ['lokasi' => 'Lapangan Timur', 'judul' => 'Tim D', 'hari_latihan' => ['minggu'], 'waktu_mulai' => '06:00', 'waktu_selesai' => '07:30'],
            ['lokasi' => 'Lapangan Timur', 'judul' => 'Draft Rahasia', 'hari_latihan' => ['senin'], 'waktu_mulai' => '06:00', 'waktu_selesai' => '07:30', 'is_published' => false],
        ];

        foreach ($schedules as $schedule) {
            InformasiBeranda::create($schedule + [
                'jenis' => InformasiBeranda::TYPE_JADWAL_LATIHAN,
                'tanggal_mulai' => '2025-01-01',
                'tanggal_selesai' => '2025-01-07',
                'is_published' => true,
            ]);
        }

        $response = $this->get(route('public.home'))->assertOk()->assertDontSee('Draft Rahasia');
        $document = new \DOMDocument;
        $previousLibxmlErrors = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        libxml_clear_errors();
        libxml_use_internal_errors($previousLibxmlErrors);
        $this->assertTrue($loaded);
        $xpath = new \DOMXPath($document);
        $south = '//table[@aria-label="Jadwal latihan mingguan - GOR Selatan"]';
        $east = '//table[@aria-label="Jadwal latihan mingguan - Lapangan Timur"]';

        $this->assertSame(1, $xpath->query($south)->length);
        $this->assertSame(1, $xpath->query($east)->length);
        $this->assertSame(8, $xpath->query($south.'/thead/tr/th')->length);
        $this->assertSame('Waktu', trim($xpath->query($south.'/thead/tr/th[1]')->item(0)->textContent));
        $this->assertSame('Senin', trim($xpath->query($south.'/thead/tr/th[2]')->item(0)->textContent));
        $this->assertSame('Minggu', trim($xpath->query($south.'/thead/tr/th[8]')->item(0)->textContent));
        $this->assertSame(1, $xpath->query($south.'/tbody/tr[th="06:00–07:30"]/td[1][.//p[text()="Tim A"] and .//p[text()="Tim B"]]')->length);
        $this->assertSame(1, $xpath->query($south.'/tbody/tr[th="06:00–07:30"]/td[3][.//p[text()="Tim A"]]')->length);
        $this->assertSame(1, $xpath->query($south.'/tbody/tr[th="08:00–09:00"]/td[2][.//p[text()="Tim C"]]')->length);
        $this->assertSame(1, $xpath->query($east.'/tbody/tr[th="06:00–07:30"]/td[7][.//p[text()="Tim D"]]')->length);
        $this->assertSame(0, $xpath->query($south.'//p[text()="Tim D"]')->length);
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
