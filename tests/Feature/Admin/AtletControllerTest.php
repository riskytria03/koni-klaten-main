<?php

namespace Tests\Feature\Admin;

use App\Models\Atlet;
use App\Models\CabangOlahraga;
use App\Models\CustomField;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AtletControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Storage::fake('local');
    }

    /**
     * @return array{Atlet, string, string}
     */
    private function athleteWithDocument(
        CabangOlahraga $cabor,
        string $name
    ): array {
        CustomField::query()->firstOrCreate(
            [
                'entity_type' => 'atlet',
                'field_key' => 'dokumen_identitas',
            ],
            [
                'label' => 'Dokumen Identitas',
                'type' => 'file',
                'is_active' => true,
            ]
        );

        $atlet = Atlet::query()->create([
            'cabang_olahraga_id' => $cabor->id,
            'nama_lengkap' => $name,
            'jenis_kelamin' => 'L',
            'status' => 'aktif',
            'custom_data' => [],
        ]);
        $path = "profile-documents/atlet/{$atlet->id}/dokumen.pdf";
        $atlet->update([
            'custom_data' => ['dokumen_identitas' => $path],
        ]);
        Storage::disk('local')->put($path, '%PDF '.$name);

        return [$atlet, 'dokumen_identitas', $path];
    }

    public function test_admin_can_view_atlet_details_and_download_uploaded_document(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin_koni');

        $cabor = CabangOlahraga::query()->create([
            'nama' => 'Atletik Detail',
            'status' => 'aktif',
        ]);
        $documentField = CustomField::query()->create([
            'entity_type' => 'atlet',
            'label' => 'Dokumen Identitas',
            'field_key' => 'dokumen_identitas',
            'type' => 'file',
            'is_active' => false,
        ]);
        $textField = CustomField::query()->create([
            'entity_type' => 'atlet',
            'label' => 'Nomor Registrasi',
            'field_key' => 'nomor_registrasi',
            'type' => 'text',
            'is_active' => false,
        ]);
        $atlet = Atlet::query()->create([
            'cabang_olahraga_id' => $cabor->id,
            'nama_lengkap' => 'Atlet Detail Uji',
            'nik' => '3301000000000123',
            'jenis_kelamin' => 'P',
            'tempat_lahir' => 'Klaten',
            'tanggal_lahir' => '2005-04-15',
            'alamat' => 'Jalan Olahraga 1',
            'no_telepon' => '08123456789',
            'email' => 'atlet-detail@example.test',
            'status' => 'aktif',
            'custom_data' => [
                $documentField->field_key => null,
                $textField->field_key => 'REG-AT-123',
            ],
        ]);
        $documentPath = "profile-documents/atlet/{$atlet->id}/ktp.pdf";
        $atlet->update([
            'custom_data' => [
                $documentField->field_key => $documentPath,
                $textField->field_key => 'REG-AT-123',
            ],
        ]);
        Storage::disk('local')->put($documentPath, '%PDF test document');

        $this->actingAs($admin)
            ->get(route('admin.atlet.index'))
            ->assertOk()
            ->assertSeeText('Lihat')
            ->assertSee(route('admin.atlet.show', $atlet));

        $this->actingAs($admin)
            ->get(route('admin.atlet.show', $atlet))
            ->assertOk()
            ->assertSeeText('Atlet Detail Uji')
            ->assertSeeText('3301000000000123')
            ->assertSeeText('Atletik Detail')
            ->assertSeeText('REG-AT-123')
            ->assertSee(route('admin.atlet.document', [
                'atlet' => $atlet,
                'field' => $documentField->field_key,
            ]));

        $this->actingAs($admin)
            ->get(route('admin.atlet.document', [
                'atlet' => $atlet,
                'field' => $documentField->field_key,
            ]))
            ->assertDownload('dokumen-identitas.pdf');
    }

    public function test_non_koni_admin_cannot_view_or_download_atlet_documents(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('admin_cabor');

        $atlet = Atlet::query()->create([
            'cabang_olahraga_id' => CabangOlahraga::query()->create([
                'nama' => 'Atletik Privat',
                'status' => 'aktif',
            ])->id,
            'nama_lengkap' => 'Atlet Privat',
            'jenis_kelamin' => 'L',
            'status' => 'aktif',
        ]);

        $this->actingAs($user)
            ->get(route('admin.atlet.show', $atlet))
            ->assertForbidden();

        $this->actingAs($user)
            ->get(route('admin.atlet.document', [
                'atlet' => $atlet,
                'field' => 'dokumen_identitas',
            ]))
            ->assertForbidden();
    }

    public function test_staff_can_view_and_download_documents_for_atlets_from_any_cabor(): void
    {
        $staff = User::factory()->create(['is_active' => true]);
        $staff->assignRole('staff_koni');
        $cabor = CabangOlahraga::query()->create([
            'nama' => 'Voli Staff',
            'status' => 'aktif',
        ]);
        [$atlet, $field] = $this->athleteWithDocument($cabor, 'Atlet Milik Staff');

        $this->actingAs($staff)
            ->get(route('staff.atlet.index'))
            ->assertOk()
            ->assertSeeText('Lihat')
            ->assertSee(route('staff.atlet.show', $atlet));

        $this->actingAs($staff)
            ->get(route('staff.atlet.show', $atlet))
            ->assertOk()
            ->assertSeeText('Atlet Milik Staff')
            ->assertSee(route('dashboard.staff-koni'))
            ->assertDontSee(route('admin.pengguna.index'))
            ->assertSee(route('staff.atlet.document', [
                'atlet' => $atlet,
                'field' => $field,
            ]))
            ->assertDontSeeText('Edit Data Atlet');

        $this->actingAs($staff)
            ->get(route('staff.atlet.document', [
                'atlet' => $atlet,
                'field' => $field,
            ]))
            ->assertDownload('dokumen-identitas.pdf');
    }

    public function test_admin_cabor_can_only_view_and_download_documents_for_its_own_atlets(): void
    {
        $cabor = CabangOlahraga::query()->create([
            'nama' => 'Karate A',
            'status' => 'aktif',
        ]);
        $otherCabor = CabangOlahraga::query()->create([
            'nama' => 'Karate B',
            'status' => 'aktif',
        ]);
        $adminCabor = User::factory()->create([
            'cabang_olahraga_id' => $cabor->id,
            'is_active' => true,
        ]);
        $adminCabor->assignRole('admin_cabor');
        [$ownedAtlet, $field] = $this->athleteWithDocument($cabor, 'Atlet Cabor A');
        [$otherAtlet] = $this->athleteWithDocument($otherCabor, 'Atlet Cabor B');

        $this->actingAs($adminCabor)
            ->get(route('cabor.atlet.index'))
            ->assertOk()
            ->assertSeeText('Lihat')
            ->assertSee(route('cabor.atlet.show', $ownedAtlet))
            ->assertDontSeeText('Atlet Cabor B');

        $this->actingAs($adminCabor)
            ->get(route('cabor.atlet.show', $ownedAtlet))
            ->assertOk()
            ->assertSeeText('Atlet Cabor A')
            ->assertSee(route('dashboard.admin-cabor'))
            ->assertDontSee(route('admin.pengguna.index'))
            ->assertSee(route('cabor.atlet.document', [
                'atlet' => $ownedAtlet,
                'field' => $field,
            ]));

        $this->actingAs($adminCabor)
            ->get(route('cabor.atlet.document', [
                'atlet' => $ownedAtlet,
                'field' => $field,
            ]))
            ->assertDownload('dokumen-identitas.pdf');

        $this->actingAs($adminCabor)
            ->get(route('cabor.atlet.show', $otherAtlet))
            ->assertNotFound();

        $this->actingAs($adminCabor)
            ->get(route('cabor.atlet.document', [
                'atlet' => $otherAtlet,
                'field' => $field,
            ]))
            ->assertNotFound();
    }
}
