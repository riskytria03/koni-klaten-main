<?php

namespace Tests\Feature;

use App\Models\Atlet;
use App\Models\CabangOlahraga;
use App\Models\CustomField;
use App\Models\IzinLatihan;
use App\Models\Pelatih;
use App\Models\Pengurus;
use App\Models\Prestasi;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkflowAndAutomaticAccountsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Storage::fake('local');
        Storage::fake('public');
    }

    private function adminKoni(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('admin_koni');

        return $user;
    }

    private function cabor(string $nama = 'Sepak Bola'): CabangOlahraga
    {
        return CabangOlahraga::create([
            'nama' => $nama,
            'status' => 'aktif',
        ]);
    }

    private function adminCabor(CabangOlahraga $cabor): User
    {
        $user = User::factory()->create([
            'name' => 'Admin Cabor',
            'email' => 'admin-'.str_replace(' ', '-', strtolower($cabor->nama)).'@example.test',
            'cabang_olahraga_id' => $cabor->id,
            'is_active' => true,
        ]);
        $user->assignRole('admin_cabor');

        return $user;
    }

    private function atletAccount(CabangOlahraga $cabor, string $email = 'atlet@example.test'): array
    {
        $user = User::factory()->create([
            'name' => 'Atlet Uji',
            'email' => $email,
            'is_active' => true,
        ]);
        $user->assignRole('atlet');

        $profile = Atlet::create([
            'cabang_olahraga_id' => $cabor->id,
            'user_id' => $user->id,
            'nama_lengkap' => 'Atlet Uji',
            'jenis_kelamin' => 'L',
            'email' => $email,
            'status' => 'aktif',
        ]);

        return [$user, $profile];
    }

    private function pelatihAccount(CabangOlahraga $cabor, string $email = 'pelatih@example.test'): array
    {
        $user = User::factory()->create([
            'name' => 'Pelatih Uji',
            'email' => $email,
            'is_active' => true,
        ]);
        $user->assignRole('pelatih');

        $profile = Pelatih::create([
            'cabang_olahraga_id' => $cabor->id,
            'user_id' => $user->id,
            'nama_lengkap' => 'Pelatih Uji',
            'jenis_kelamin' => 'L',
            'email' => $email,
            'status' => 'aktif',
        ]);

        return [$user, $profile];
    }

    public function test_rejected_achievements_show_status_and_reason_to_atlet_and_pelatih(): void
    {
        $cabor = $this->cabor();
        $admin = $this->adminCabor($cabor);

        [$atletUser, $atlet] = $this->atletAccount($cabor);
        [$pelatihUser, $pelatih] = $this->pelatihAccount($cabor);

        $items = [
            [$atletUser, $atlet, 'atlet', 'atlet'],
            [$pelatihUser, $pelatih, 'pelatih', 'pelatih'],
        ];

        foreach ($items as [$user, $profile, $kind, $relation]) {
            $prestasi = Prestasi::create([
                $relation.'_id' => $profile->id,
                'cabang_olahraga_id' => $cabor->id,
                'nama_kejuaraan' => 'Prestasi '.$kind,
                'tingkat' => 'kabupaten',
                'hasil' => 'Juara 1',
                'tanggal_prestasi' => now()->subDay()->toDateString(),
                'bukti_path' => 'prestasi/'.$kind.'/bukti.pdf',
                'bukti_original_name' => 'bukti.pdf',
                'status' => 'menunggu_verifikasi',
            ]);

            $this->actingAs($admin)->post(route('cabor.prestasi.review', $prestasi), [
                'status' => 'ditolak',
                'catatan_verifikasi' => 'Bukti belum sesuai ketentuan verifikasi.',
            ])->assertRedirect(route('cabor.prestasi.index'));

            $this->assertDatabaseHas('prestasis', [
                'id' => $prestasi->id,
                'status' => 'ditolak',
                'catatan_verifikasi' => 'Bukti belum sesuai ketentuan verifikasi.',
            ]);

            $this->actingAs($user)->get(route($kind.'.prestasi.index'))
                ->assertOk()
                ->assertSeeText('Ditolak')
                ->assertSeeText('Bukti belum sesuai ketentuan verifikasi.');
        }
    }

    public function test_rejecting_achievement_without_reason_returns_visible_validation_error(): void
    {
        $cabor = $this->cabor();
        $admin = $this->adminCabor($cabor);
        [, $atlet] = $this->atletAccount($cabor);

        $prestasi = Prestasi::create([
            'atlet_id' => $atlet->id,
            'cabang_olahraga_id' => $cabor->id,
            'nama_kejuaraan' => 'Prestasi Tanpa Catatan',
            'tingkat' => 'kabupaten',
            'hasil' => 'Juara 2',
            'tanggal_prestasi' => now()->subDay()->toDateString(),
            'bukti_path' => 'prestasi/atlet/bukti.pdf',
            'bukti_original_name' => 'bukti.pdf',
            'status' => 'menunggu_verifikasi',
        ]);

        $this->actingAs($admin)->from(route('cabor.prestasi.index'))
            ->post(route('cabor.prestasi.review', $prestasi), [
                'status' => 'ditolak',
            ])
            ->assertRedirect(route('cabor.prestasi.index'))
            ->assertSessionHasErrors('catatan_verifikasi');

        $this->assertDatabaseHas('prestasis', [
            'id' => $prestasi->id,
            'status' => 'menunggu_verifikasi',
        ]);
    }

    public function test_admin_cabor_can_reject_training_permission_and_owner_sees_decision(): void
    {
        $cabor = $this->cabor();
        [$atletUser] = $this->atletAccount($cabor);
        $admin = $this->adminCabor($cabor);

        $this->actingAs($atletUser)->post(route('atlet.izin-latihan.store'), [
            'tujuan' => 'KONI Kabupaten Klaten',
            'keperluan' => 'Mengikuti pemusatan latihan',
            'tanggal_mulai' => now()->addDays(2)->toDateString(),
            'file' => UploadedFile::fake()->create('izin.pdf', 100, 'application/pdf'),
        ])->assertRedirect(route('atlet.izin-latihan.index'));

        $izin = IzinLatihan::firstOrFail();

        $this->actingAs($admin)->post(route('cabor.izin-latihan.keputusan', $izin), [
            'status' => 'ditolak',
            'catatan_admin' => 'Jadwal latihan belum dapat disetujui.',
        ])->assertRedirect(route('cabor.izin-latihan.index'));

        $this->assertDatabaseHas('izin_latihans', [
            'id' => $izin->id,
            'status' => 'ditolak',
            'catatan_admin' => 'Jadwal latihan belum dapat disetujui.',
            'diproses_oleh' => $admin->id,
        ]);

        $this->actingAs($atletUser)->get(route('atlet.izin-latihan.index'))
            ->assertOk()
            ->assertSeeText('Ditolak')
            ->assertSeeText('Jadwal latihan belum dapat disetujui.');
    }

    public function test_admin_cabor_can_approve_training_permission(): void
    {
        $cabor = $this->cabor();
        [$atletUser] = $this->atletAccount($cabor);
        $admin = $this->adminCabor($cabor);

        $this->actingAs($atletUser)->post(route('atlet.izin-latihan.store'), [
            'tujuan' => 'KONI Kabupaten Klaten',
            'keperluan' => 'Mengikuti latihan resmi',
            'tanggal_mulai' => now()->addDays(4)->toDateString(),
            'file' => UploadedFile::fake()->create('izin-disetujui.pdf', 100, 'application/pdf'),
        ])->assertRedirect(route('atlet.izin-latihan.index'));

        $izin = IzinLatihan::firstOrFail();

        $this->actingAs($admin)->post(route('cabor.izin-latihan.keputusan', $izin), [
            'status' => 'disetujui',
        ])->assertRedirect(route('cabor.izin-latihan.index'));

        $this->assertDatabaseHas('izin_latihans', [
            'id' => $izin->id,
            'status' => 'disetujui',
            'diproses_oleh' => $admin->id,
        ]);

        $this->actingAs($atletUser)->get(route('atlet.izin-latihan.index'))
            ->assertOk()
            ->assertSeeText('Disetujui');
    }

    public function test_admin_cabor_cannot_decide_permission_from_another_branch(): void
    {
        $caborA = $this->cabor('Sepak Bola');
        $caborB = $this->cabor('Bola Voli');
        [$atletUser] = $this->atletAccount($caborB, 'atlet-b@example.test');
        $adminA = $this->adminCabor($caborA);

        $this->actingAs($atletUser)->post(route('atlet.izin-latihan.store'), [
            'tujuan' => 'KONI',
            'keperluan' => 'Latihan',
            'tanggal_mulai' => now()->addDays(2)->toDateString(),
            'file' => UploadedFile::fake()->create('izin.pdf', 100, 'application/pdf'),
        ])->assertRedirect();

        $izin = IzinLatihan::firstOrFail();

        $this->actingAs($adminA)->post(route('cabor.izin-latihan.keputusan', $izin), [
            'status' => 'disetujui',
        ])->assertNotFound();
    }

    public function test_adding_cabor_automatically_creates_admin_cabor_account(): void
    {
        $this->actingAs($this->adminKoni())->post(route('admin.cabor.store'), [
            'nama' => 'Renang Uji',
            'admin_name' => 'Admin Renang',
            'admin_username' => 'admin_renang',
            'status' => 'aktif',
        ])->assertRedirect(route('admin.cabor.index'));

        $cabor = CabangOlahraga::where('nama', 'Renang Uji')->firstOrFail();
        $user = User::where('username', 'admin_renang')->firstOrFail();

        $this->assertNull($user->email);
        $this->assertTrue($user->hasRole('admin_cabor'));
        $this->assertSame($cabor->id, $user->cabang_olahraga_id);
        $this->assertTrue(Hash::check(config('account_defaults.passwords.admin_cabor'), $user->password));
    }

    public function test_adding_atlet_automatically_creates_and_links_atlet_account(): void
    {
        $cabor = $this->cabor();

        $this->actingAs($this->adminKoni())->post(route('admin.atlet.store'), [
            'cabang_olahraga_id' => $cabor->id,
            'nama_lengkap' => 'Atlet Otomatis',
            'nik' => '3301000000000002',
            'jenis_kelamin' => 'L',
            'tanggal_lahir' => '2003-01-13',
            'email' => 'atlet.otomatis@example.test',
            'status' => 'aktif',
        ])->assertRedirect(route('admin.atlet.index'));

        $profile = Atlet::where('email', 'atlet.otomatis@example.test')->firstOrFail();
        $user = User::where('email', 'atlet.otomatis@example.test')->firstOrFail();

        $this->assertTrue($user->hasRole('atlet'));
        $this->assertSame($user->id, $profile->user_id);
        $this->assertTrue(Hash::check('13012003', $user->password));
        $this->assertTrue($user->must_change_password);
    }

    public function test_admin_cabor_adding_atlet_automatically_creates_atlet_account(): void
    {
        $cabor = $this->cabor();
        $admin = $this->adminCabor($cabor);

        $this->actingAs($admin)->post(route('cabor.atlet.store'), [
            'nama_lengkap' => 'Atlet dari Admin Cabor',
            'nik' => '3301000000000003',
            'jenis_kelamin' => 'L',
            'tanggal_lahir' => '2003-01-13',
            'email' => 'atlet.cabor@example.test',
            'status' => 'aktif',
        ])->assertRedirect(route('cabor.atlet.index'));

        $profile = Atlet::where('email', 'atlet.cabor@example.test')->firstOrFail();
        $user = User::where('email', 'atlet.cabor@example.test')->firstOrFail();

        $this->assertTrue($user->hasRole('atlet'));
        $this->assertSame($cabor->id, $profile->cabang_olahraga_id);
        $this->assertSame($user->id, $profile->user_id);
        $this->assertTrue(Hash::check('13012003', $user->password));
        $this->assertTrue($user->must_change_password);
    }

    public function test_new_athlete_requires_nik_and_birth_date_for_automatic_account(): void
    {
        $cabor = $this->cabor();

        $this->actingAs($this->adminCabor($cabor))
            ->post(route('cabor.atlet.store'), [
                'nama_lengkap' => 'Atlet Belum Lengkap',
                'jenis_kelamin' => 'L',
                'email' => 'belum-lengkap@example.test',
                'status' => 'aktif',
            ])
            ->assertSessionHasErrors(['nik', 'tanggal_lahir']);

        $this->assertDatabaseMissing('atlets', ['email' => 'belum-lengkap@example.test']);
        $this->assertDatabaseMissing('users', ['email' => 'belum-lengkap@example.test']);
    }

    public function test_legacy_athlete_can_create_account_on_first_login_and_must_change_password(): void
    {
        $profile = Atlet::create([
            'cabang_olahraga_id' => $this->cabor()->id,
            'nama_lengkap' => 'Atlet Lama',
            'nik' => '3301000000000004',
            'jenis_kelamin' => 'L',
            'tanggal_lahir' => '2003-01-13',
            'email' => 'atlet.lama@example.test',
            'status' => 'aktif',
        ]);

        $this->post('/login', ['username' => $profile->nik, 'password' => '13012003'])
            ->assertRedirect();

        $user = $profile->fresh()->user;
        $this->assertNotNull($user);
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->must_change_password);
        $this->get(route('dashboard'))->assertRedirect(route('account.password.edit'));
    }

    public function test_legacy_athlete_login_does_not_create_account_with_wrong_password_or_conflicting_email(): void
    {
        $existing = User::factory()->create(['email' => 'existing@example.test']);
        $profile = Atlet::create([
            'cabang_olahraga_id' => $this->cabor()->id,
            'nama_lengkap' => 'Atlet Lama',
            'nik' => '3301000000000005',
            'jenis_kelamin' => 'L',
            'tanggal_lahir' => '2003-01-13',
            'email' => $existing->email,
            'status' => 'aktif',
        ]);
        $originalPassword = $existing->password;

        $this->post('/login', ['username' => $profile->nik, 'password' => '00000000'])->assertSessionHasErrors();
        $this->post('/login', ['username' => $profile->nik, 'password' => '13012003'])->assertSessionHasErrors();

        $this->assertGuest();
        $this->assertNull($profile->fresh()->user_id);
        $this->assertSame($originalPassword, $existing->fresh()->password);
    }

    public function test_legacy_athlete_login_does_not_create_account_without_birth_date_or_for_inactive_profile(): void
    {
        $cabor = $this->cabor();
        $incomplete = Atlet::create([
            'cabang_olahraga_id' => $cabor->id,
            'nama_lengkap' => 'Atlet Belum Lengkap',
            'nik' => '3301000000000006',
            'jenis_kelamin' => 'L',
            'email' => 'belum-lengkap@example.test',
            'status' => 'aktif',
        ]);
        $inactive = Atlet::create([
            'cabang_olahraga_id' => $cabor->id,
            'nama_lengkap' => 'Atlet Nonaktif',
            'nik' => '3301000000000007',
            'jenis_kelamin' => 'L',
            'tanggal_lahir' => '2003-01-13',
            'email' => 'nonaktif@example.test',
            'status' => 'nonaktif',
        ]);

        $this->post('/login', ['username' => $incomplete->nik, 'password' => '13012003'])->assertSessionHasErrors();
        $this->post('/login', ['username' => $inactive->nik, 'password' => '13012003'])->assertSessionHasErrors();

        $this->assertGuest();
        $this->assertNull($incomplete->fresh()->user_id);
        $this->assertNull($inactive->fresh()->user_id);
    }

    public function test_admin_athlete_list_marks_incomplete_legacy_profiles(): void
    {
        Atlet::create([
            'cabang_olahraga_id' => $this->cabor()->id,
            'nama_lengkap' => 'Atlet Belum Lengkap',
            'jenis_kelamin' => 'L',
            'status' => 'aktif',
        ]);

        $this->actingAs($this->adminKoni())
            ->get(route('admin.atlet.index'))
            ->assertOk()
            ->assertSeeText('Atlet Belum Lengkap')
            ->assertSeeText('Lengkapi NIK, tanggal lahir, dan email.');
    }

    public function test_existing_athlete_account_keeps_its_password_when_profile_is_edited(): void
    {
        $cabor = $this->cabor();
        [$user, $profile] = $this->atletAccount($cabor, 'lama@example.test');
        $profile->update(['nik' => '3301000000000008', 'tanggal_lahir' => '2003-01-13']);
        $originalPassword = $user->password;

        $this->actingAs($this->adminKoni())->put(route('admin.atlet.update', $profile), [
            'cabang_olahraga_id' => $cabor->id,
            'nama_lengkap' => $profile->nama_lengkap,
            'nik' => $profile->nik,
            'jenis_kelamin' => 'L',
            'tanggal_lahir' => '2003-01-13',
            'email' => $profile->email,
            'status' => 'aktif',
        ])->assertRedirect(route('admin.atlet.index'));

        $this->assertSame($originalPassword, $user->fresh()->password);
    }

    public function test_admin_can_retain_and_replace_required_pdf_documents_for_atlet_and_pelatih(): void
    {
        $cabor = $this->cabor();
        $admin = $this->adminKoni();
        [, $atlet] = $this->atletAccount($cabor, 'dokumen-atlet@example.test');
        [, $pelatih] = $this->pelatihAccount($cabor, 'dokumen-pelatih@example.test');

        $atlet->update([
            'nik' => '3301000000000101',
            'tanggal_lahir' => '2003-01-13',
        ]);

        $profiles = [
            [
                'atlet',
                $atlet,
                'admin.atlet.update',
                [
                    'cabang_olahraga_id' => $cabor->id,
                    'nama_lengkap' => $atlet->nama_lengkap,
                    'nik' => $atlet->nik,
                    'jenis_kelamin' => 'L',
                    'tanggal_lahir' => '2003-01-13',
                    'email' => $atlet->email,
                    'status' => 'aktif',
                ],
            ],
            [
                'pelatih',
                $pelatih,
                'admin.pelatih.update',
                [
                    'cabang_olahraga_id' => $cabor->id,
                    'nama_lengkap' => $pelatih->nama_lengkap,
                    'jenis_kelamin' => 'L',
                    'email' => $pelatih->email,
                    'status' => 'aktif',
                ],
            ],
        ];

        foreach ($profiles as [$entityType, $profile, $routeName, $payload]) {
            $fieldKey = 'dokumen_pendukung';
            $oldPath = "profile-documents/{$entityType}/{$profile->id}/dokumen-lama.pdf";

            CustomField::query()->create([
                'entity_type' => $entityType,
                'label' => 'Dokumen Pendukung',
                'field_key' => $fieldKey,
                'type' => 'file',
                'is_required' => true,
                'is_active' => true,
            ]);
            Storage::disk('local')->put($oldPath, 'dokumen lama');
            $profile->update(['custom_data' => [$fieldKey => $oldPath]]);

            $this->actingAs($admin)
                ->put(route($routeName, $profile), $payload)
                ->assertRedirect(route("admin.{$entityType}.index"));

            $this->assertSame($oldPath, $profile->fresh()->custom_data[$fieldKey]);
            Storage::disk('local')->assertExists($oldPath);

            $this->actingAs($admin)
                ->put(route($routeName, $profile), [
                    ...$payload,
                    'custom_data' => [
                        $fieldKey => UploadedFile::fake()->create(
                            'dokumen-baru.pdf',
                            100,
                            'application/pdf'
                        ),
                    ],
                ])
                ->assertRedirect(route("admin.{$entityType}.index"));

            $newPath = $profile->fresh()->custom_data[$fieldKey];
            $this->assertNotSame($oldPath, $newPath);
            Storage::disk('local')->assertExists($newPath);
            Storage::disk('local')->assertMissing($oldPath);
        }

    }

    public function test_admin_can_create_atlet_and_pelatih_with_pdf_documents(): void
    {
        $cabor = $this->cabor();
        $admin = $this->adminKoni();

        foreach (['atlet', 'pelatih'] as $entityType) {
            $fieldKey = 'dokumen_pendukung';
            CustomField::query()->create([
                'entity_type' => $entityType,
                'label' => 'Dokumen Pendukung',
                'field_key' => $fieldKey,
                'type' => 'file',
                'is_required' => true,
                'is_active' => true,
            ]);

            $payload = [
                'cabang_olahraga_id' => $cabor->id,
                'nama_lengkap' => 'Profil Dokumen '.ucfirst($entityType),
                'jenis_kelamin' => 'L',
                'email' => $entityType.'-dokumen@example.test',
                'status' => 'aktif',
                'custom_data' => [
                    $fieldKey => UploadedFile::fake()->create(
                        $entityType.'-dokumen.pdf',
                        100,
                        'application/pdf'
                    ),
                ],
            ];
            $routeName = "admin.{$entityType}.store";

            if ($entityType === 'atlet') {
                $payload['nik'] = '3301000000000111';
                $payload['tanggal_lahir'] = '2003-01-13';
            }

            $this->actingAs($admin)
                ->post(route($routeName), $payload)
                ->assertRedirect(route("admin.{$entityType}.index"));

            $profile = $entityType === 'atlet'
                ? Atlet::query()->where('email', $payload['email'])->firstOrFail()
                : Pelatih::query()->where('email', $payload['email'])->firstOrFail();
            $documentPath = $profile->custom_data[$fieldKey];

            Storage::disk('local')->assertExists($documentPath);
            $this->assertStringStartsWith(
                "profile-documents/{$entityType}/{$profile->id}/",
                $documentPath
            );
        }
    }

    public function test_existing_athlete_cannot_login_using_birth_date_instead_of_existing_password(): void
    {
        $cabor = $this->cabor();
        [$user, $profile] = $this->atletAccount($cabor, 'lama@example.test');
        $profile->update(['nik' => '3301000000000009', 'tanggal_lahir' => '2003-01-13']);
        $originalPassword = $user->password;

        $this->post('/login', ['username' => $profile->nik, 'password' => '13012003'])
            ->assertSessionHasErrors();

        $this->assertGuest();
        $this->assertSame($originalPassword, $user->fresh()->password);
    }

    public function test_admin_cabor_adding_pelatih_automatically_creates_pelatih_account(): void
    {
        $cabor = $this->cabor();
        $admin = $this->adminCabor($cabor);

        $this->actingAs($admin)->post(route('cabor.pelatih.store'), [
            'nama_lengkap' => 'Pelatih dari Admin Cabor',
            'jenis_kelamin' => 'P',
            'email' => 'pelatih.cabor@example.test',
            'status' => 'aktif',
        ])->assertRedirect(route('cabor.pelatih.index'));

        $profile = Pelatih::where('email', 'pelatih.cabor@example.test')->firstOrFail();
        $user = User::where('email', 'pelatih.cabor@example.test')->firstOrFail();

        $this->assertTrue($user->hasRole('pelatih'));
        $this->assertSame($cabor->id, $profile->cabang_olahraga_id);
        $this->assertSame($user->id, $profile->user_id);
    }

    public function test_adding_pelatih_automatically_creates_and_links_pelatih_account(): void
    {
        $cabor = $this->cabor();

        $this->actingAs($this->adminKoni())->post(route('admin.pelatih.store'), [
            'cabang_olahraga_id' => $cabor->id,
            'nama_lengkap' => 'Pelatih Otomatis',
            'jenis_kelamin' => 'P',
            'email' => 'pelatih.otomatis@example.test',
            'status' => 'aktif',
        ])->assertRedirect(route('admin.pelatih.index'));

        $profile = Pelatih::where('email', 'pelatih.otomatis@example.test')->firstOrFail();
        $user = User::where('email', 'pelatih.otomatis@example.test')->firstOrFail();

        $this->assertTrue($user->hasRole('pelatih'));
        $this->assertSame($user->id, $profile->user_id);
        $this->assertTrue(Hash::check(config('account_defaults.passwords.pelatih'), $user->password));
    }

    public function test_adding_koni_level_official_with_checkbox_automatically_creates_staff_account(): void
    {
        $this->actingAs($this->adminKoni())->post(route('admin.struktur-organisasi.store'), [
            'nama_lengkap' => 'Staff KONI Otomatis',
            'jabatan' => 'Staff Administrasi',
            'email' => 'staff.otomatis@example.test',
            'buat_akun_staff' => 1,
            'urutan' => 1,
            'status' => 'aktif',
        ])->assertRedirect(route('admin.struktur-organisasi.index'));

        $pengurus = Pengurus::where('email', 'staff.otomatis@example.test')->firstOrFail();
        $user = User::where('email', 'staff.otomatis@example.test')->firstOrFail();

        $this->assertTrue($user->hasRole('staff_koni'));
        $this->assertSame($user->id, $pengurus->user_id);
        $this->assertTrue(Hash::check(config('account_defaults.passwords.staff_koni'), $user->password));
    }
}
