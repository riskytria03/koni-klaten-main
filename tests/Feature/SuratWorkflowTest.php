<?php

namespace Tests\Feature;

use App\Models\CabangOlahraga;
use App\Models\DocumentFolder;
use App\Models\ProfilKoni;
use App\Models\StoredDocument;
use App\Models\Surat;
use App\Models\TemplateSurat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SuratWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin_koni', 'ketua_koni', 'sekretaris_koni', 'staff_koni', 'admin_cabor', 'atlet', 'pelatih', 'atlet_pelatih'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Storage::fake('local');
    }

    private function userWithRole(string $role, ?CabangOlahraga $cabor = null): User
    {
        $user = User::factory()->create([
            'cabang_olahraga_id' => $cabor?->id,
            'is_active' => true,
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function cabor(string $name): CabangOlahraga
    {
        return CabangOlahraga::create(['nama' => $name, 'status' => 'aktif']);
    }

    private function createAndSubmitSurat(User $adminCabor, string $perihal = 'Permohonan rekomendasi kegiatan'): Surat
    {
        $this->actingAs($adminCabor)
            ->post(route('cabor.surat.store'), [
                'perihal' => $perihal,
                'jenis_surat' => 'permohonan',
                'nomor_surat' => '001/KONI-UJI/XI/2026',
                'tanggal_surat' => now()->toDateString(),
                'ringkasan' => 'Permohonan dukungan kegiatan cabang olahraga.',
                'file' => UploadedFile::fake()->create('surat-permohonan.pdf', 20, 'application/pdf'),
            ])
            ->assertSessionHasNoErrors();

        $surat = Surat::query()->where('perihal', $perihal)->firstOrFail();
        $this->assertSame(Surat::STATUS_DRAFT, $surat->status);

        $this->actingAs($adminCabor)
            ->post(route('cabor.surat.submit', $surat))
            ->assertRedirect(route('cabor.surat.show', $surat));

        $surat->refresh();
        $this->assertSame(Surat::STATUS_DIAJUKAN, $surat->status);

        return $surat;
    }

    public function test_admin_cabor_staff_and_admin_koni_follow_the_required_letter_route(): void
    {
        $cabor = $this->cabor('Bulutangkis Surat Uji');
        $adminCabor = $this->userWithRole('admin_cabor', $cabor);
        $staff = $this->userWithRole('staff_koni');
        $admin = $this->userWithRole('admin_koni');
        $ketua = $this->userWithRole('ketua_koni');

        $surat = $this->createAndSubmitSurat($adminCabor);

        // Admin KONI belum boleh melihat surat sebelum Staff meneruskannya.
        $this->actingAs($admin)
            ->get(route('admin.persuratan.show', $surat))
            ->assertNotFound();

        $this->actingAs($staff)
            ->get(route('staff.surat.index'))
            ->assertOk()
            ->assertSee($surat->perihal);

        $this->actingAs($staff)
            ->post(route('staff.surat.teruskan', $surat), [
                'catatan_staff' => 'Dokumen telah diperiksa dan diteruskan.',
            ])
            ->assertRedirect(route('staff.surat.show', $surat));

        $this->assertDatabaseHas('surats', [
            'id' => $surat->id,
            'status' => Surat::STATUS_DITERUSKAN,
            'staff_id' => $staff->id,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.persuratan.index'))
            ->assertOk()
            ->assertSee($surat->perihal);

        // Admin KONI bertindak sebagai master administrator, bukan pemberi keputusan.
        $this->actingAs($admin)
            ->post(route('admin.persuratan.keputusan', $surat), [
                'keputusan_admin' => 'diterima',
                'catatan_admin' => 'Percobaan keputusan oleh Admin KONI.',
            ])
            ->assertForbidden();

        $this->actingAs($ketua)
            ->post(route('admin.persuratan.keputusan', $surat), [
                'keputusan_admin' => 'diterima',
                'catatan_admin' => 'Permohonan disetujui oleh Ketua KONI.',
            ])
            ->assertRedirect(route('admin.persuratan.show', $surat));

        $this->assertDatabaseHas('surats', [
            'id' => $surat->id,
            'status' => Surat::STATUS_MENUNGGU_PENYAMPAIAN,
            'keputusan_admin' => 'diterima',
            'admin_koni_id' => $ketua->id,
            'decision_by_role' => 'ketua_koni',
        ]);

        // Admin Cabor belum boleh melihat isi keputusan sebelum Staff menyampaikan hasil.
        $this->actingAs($adminCabor)
            ->get(route('cabor.surat.show', $surat))
            ->assertOk()
            ->assertDontSee('Permohonan disetujui.')
            ->assertDontSee('Diterima');

        $this->actingAs($staff)
            ->post(route('staff.surat.sampaikan', $surat))
            ->assertRedirect(route('staff.surat.show', $surat));

        $surat->refresh();
        $this->assertSame(Surat::STATUS_DITERIMA, $surat->status);
        $this->assertNotNull($surat->disampaikan_at);

        $this->actingAs($adminCabor)
            ->get(route('cabor.surat.show', $surat))
            ->assertOk()
            ->assertSee('Permohonan disetujui oleh Ketua KONI.')
            ->assertSee('Diterima');

        $this->assertDatabaseCount('surat_activities', 5);
    }

    public function test_admin_revision_must_be_returned_by_staff_before_admin_cabor_can_see_it(): void
    {
        $cabor = $this->cabor('Atletik Surat Revisi Uji');
        $adminCabor = $this->userWithRole('admin_cabor', $cabor);
        $staff = $this->userWithRole('staff_koni');
        $ketua = $this->userWithRole('ketua_koni');
        $surat = $this->createAndSubmitSurat($adminCabor, 'Permohonan yang perlu revisi');

        $this->actingAs($staff)
            ->post(route('staff.surat.teruskan', $surat), [])
            ->assertRedirect(route('staff.surat.show', $surat));

        $this->actingAs($ketua)
            ->post(route('admin.persuratan.keputusan', $surat), [
                'keputusan_admin' => 'revisi',
                'catatan_admin' => 'Mohon lampirkan surat pengantar resmi.',
            ])
            ->assertRedirect(route('admin.persuratan.show', $surat));

        $surat->refresh();
        $this->assertSame(Surat::STATUS_PERLU_REVISI_STAFF, $surat->status);

        $this->actingAs($adminCabor)
            ->get(route('cabor.surat.show', $surat))
            ->assertNotFound();

        $this->actingAs($staff)
            ->post(route('staff.surat.revisi', $surat), [
                'catatan_staff' => 'Admin KONI meminta surat pengantar resmi. Mohon dilengkapi.',
            ])
            ->assertRedirect(route('staff.surat.show', $surat));

        $this->assertDatabaseHas('surats', [
            'id' => $surat->id,
            'status' => Surat::STATUS_REVISI,
        ]);

        $this->actingAs($adminCabor)
            ->get(route('cabor.surat.show', $surat))
            ->assertOk()
            ->assertSee('Mohon lampirkan surat pengantar resmi.')
            ->assertSee('Mohon dilengkapi.');
    }

    public function test_staff_cannot_see_or_forward_an_unsubmitted_draft(): void
    {
        $cabor = $this->cabor('Renang Surat Draft Uji');
        $adminCabor = $this->userWithRole('admin_cabor', $cabor);
        $staff = $this->userWithRole('staff_koni');

        $this->actingAs($adminCabor)
            ->post(route('cabor.surat.store'), [
                'perihal' => 'Draft surat yang belum diajukan',
                'jenis_surat' => 'permohonan',
                'tanggal_surat' => now()->toDateString(),
                'file' => UploadedFile::fake()->create('draft.pdf', 10, 'application/pdf'),
            ]);

        $draft = Surat::query()->where('perihal', 'Draft surat yang belum diajukan')->firstOrFail();

        $this->actingAs($staff)
            ->get(route('staff.surat.show', $draft))
            ->assertNotFound();

        $this->actingAs($staff)
            ->post(route('staff.surat.teruskan', $draft))
            ->assertNotFound();
    }

    public function test_admin_cabor_cannot_access_letters_from_another_branch(): void
    {
        $ownBranch = $this->cabor('Karate Surat Sendiri');
        $otherBranch = $this->cabor('Panahan Surat Lain');
        $adminCabor = $this->userWithRole('admin_cabor', $ownBranch);
        $creator = $this->userWithRole('admin_cabor', $otherBranch);
        $surat = $this->createAndSubmitSurat($creator, 'Surat milik cabang lain');

        $this->actingAs($adminCabor)
            ->get(route('cabor.surat.show', $surat))
            ->assertNotFound();
    }

    public function test_internal_roles_can_open_the_letter_editor_but_members_cannot(): void
    {
        $cabor = $this->cabor('Editor Surat Uji');
        $routeByRole = [
            'admin_koni' => 'admin.persuratan.create',
            'ketua_koni' => 'admin.persuratan.create',
            'sekretaris_koni' => 'sekretaris.surat.create',
            'staff_koni' => 'staff.surat.create',
            'admin_cabor' => 'cabor.surat.create',
        ];

        foreach ($routeByRole as $role => $routeName) {
            $user = $this->userWithRole($role, $role === 'admin_cabor' ? $cabor : null);

            $this->actingAs($user)
                ->get(route($routeName))
                ->assertOk()
                ->assertSee('Buat Surat KONI')
                ->assertDontSee('data-letter-editor');
        }

        $athlete = $this->userWithRole('atlet');
        $this->actingAs($athlete)
            ->get(route('cabor.surat.create'))
            ->assertForbidden();
    }

    public function test_editor_submission_sanitizes_content_and_uses_the_shared_letterhead(): void
    {
        ProfilKoni::current()->update(['letter_editor_enabled' => true]);
        $admin = $this->userWithRole('admin_koni');
        $staff = $this->userWithRole('staff_koni');

        $this->actingAs($admin)
            ->post(route('admin.persuratan.store'), [
                'perihal' => 'LPJ kegiatan KONI',
                'jenis_surat' => 'lpj',
                'tanggal_surat' => now()->toDateString(),
                'penerima_nama' => 'Ketua KONI',
                'unit_name' => 'Bidang Pembinaan Prestasi',
                'body_html' => '<p>Isi <strong>laporan</strong></p><script>window.pwned=1</script><img src="x" onerror="window.pwned=2"><a href="javascript:alert(1)" onclick="window.pwned=3">tautan</a>',
                'submit' => '1',
            ])
            ->assertRedirect(route('admin.persuratan.show', Surat::query()->where('perihal', 'LPJ kegiatan KONI')->firstOrFail()));

        $surat = Surat::query()->where('perihal', 'LPJ kegiatan KONI')->firstOrFail();
        $this->assertSame(Surat::STATUS_DIAJUKAN, $surat->status);
        $this->assertSame('lpj', $surat->jenis_surat);
        $this->assertStringContainsString('<strong>laporan</strong>', $surat->body_html);
        $this->assertStringNotContainsString('<script', $surat->body_html);
        $this->assertStringNotContainsString('onerror', $surat->body_html);
        $this->assertStringNotContainsString('onclick', $surat->body_html);
        $this->assertStringNotContainsString('javascript:', $surat->body_html);
        $this->assertSame('KONI Klaten', $surat->kop_snapshot['nama_singkat']);

        $this->actingAs($staff)
            ->get(route('staff.surat.print', $surat))
            ->assertOk()
            ->assertSee('Komite Olahraga Nasional Indonesia Kabupaten Klaten')
            ->assertSee('Isi')
            ->assertDontSee('window.pwned');
    }

    public function test_disabled_editor_requires_upload_and_preserves_existing_editor_content(): void
    {
        $cabor = $this->cabor('Cabor Dokumen');
        $user = $this->userWithRole('admin_cabor', $cabor);
        $payload = [
            'perihal' => 'Surat dokumen',
            'jenis_surat' => 'lpj',
            'tanggal_surat' => now()->toDateString(),
            'body_html' => '<p>Isi yang tidak diizinkan</p>',
        ];

        $this->actingAs($user)->post(route('cabor.surat.store'), $payload)
            ->assertSessionHasErrors('file');
        $this->post(route('cabor.surat.store'), $payload + [
            'file' => UploadedFile::fake()->create('surat.pdf', 20, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $surat = Surat::query()->where('perihal', 'Surat dokumen')->firstOrFail();
        $this->assertNull($surat->body_html);
        $surat->update([
            'body_html' => '<p>Isi lama</p>',
            'penerima_nama' => 'Penerima lama',
            'unit_name' => 'Unit lama',
        ]);
        $this->put(route('cabor.surat.update', $surat), $payload + ['submit' => '1'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('cabor.surat.show', $surat));

        $surat->refresh();
        $this->assertSame('<p>Isi lama</p>', $surat->body_html);
        $this->assertSame('Penerima lama', $surat->penerima_nama);
        $this->assertSame('Unit lama', $surat->unit_name);
        $this->assertSame(Surat::STATUS_DIAJUKAN, $surat->status);

        $this->get(route('cabor.surat.create'))
            ->assertOk()
            ->assertDontSee('Kop surat utama')
            ->assertDontSee('diambil dari Pengaturan Profil KONI')
            ->assertSee('Kirim Langsung ke Staff');
    }

    public function test_only_master_admin_can_enable_letter_editor(): void
    {
        $admin = $this->userWithRole('admin_koni');
        $ketua = $this->userWithRole('ketua_koni');
        $data = [
            'nama_organisasi' => 'KONI Klaten',
            'nama_singkat' => 'KONI',
            'letter_editor_enabled' => '1',
        ];

        $this->actingAs($ketua)->put(route('admin.settings.update'), $data)->assertForbidden();
        $this->assertFalse(ProfilKoni::current()->letter_editor_enabled);
        $this->actingAs($admin)->put(route('admin.settings.update'), $data)->assertSessionHasNoErrors();
        $this->assertTrue(ProfilKoni::current()->letter_editor_enabled);
        $this->get(route('admin.persuratan.create'))->assertSee('data-letter-editor');
    }

    public function test_uploaded_letter_and_reply_can_be_sent_without_the_editor(): void
    {
        $cabor = $this->cabor('Cabang Kirim Unggahan');
        $creator = $this->userWithRole('admin_cabor', $cabor);
        $staff = $this->userWithRole('staff_koni');

        $this->actingAs($creator)->post(route('cabor.surat.store'), [
            'perihal' => 'Surat langsung dikirim',
            'jenis_surat' => 'lpj',
            'tanggal_surat' => now()->toDateString(),
            'file' => UploadedFile::fake()->create('keterangan.pdf', 20, 'application/pdf'),
            'submit' => '1',
        ])->assertSessionHasNoErrors();
        $original = Surat::query()->where('perihal', 'Surat langsung dikirim')->firstOrFail();
        $this->assertSame(Surat::STATUS_DIAJUKAN, $original->status);

        $this->actingAs($staff)->post(route('staff.surat.reply.store', $original), [
            'perihal' => 'Balasan dengan unggahan',
            'tanggal_surat' => now()->toDateString(),
            'file' => UploadedFile::fake()->create('balasan.pdf', 20, 'application/pdf'),
            'submit' => '1',
        ])->assertSessionHasNoErrors();
        $reply = Surat::query()->where('perihal', 'Balasan dengan unggahan')->firstOrFail();
        $this->assertSame(Surat::STATUS_DIAJUKAN, $reply->status);
        $this->assertSame($cabor->id, $reply->cabang_olahraga_id);
        $this->get(route('arsip-dokumen.index'))->assertDontSee('balasan.pdf');
    }

    public function test_new_letter_archive_follows_cabor_and_workflow_permissions(): void
    {
        $cabor = $this->cabor('Cabang Arsip Satu');
        $otherCabor = $this->cabor('Cabang Arsip Dua');
        $creator = $this->userWithRole('admin_cabor', $cabor);
        $other = $this->userWithRole('admin_cabor', $otherCabor);
        $staff = $this->userWithRole('staff_koni');
        $ketua = $this->userWithRole('ketua_koni');
        $secretary = $this->userWithRole('sekretaris_koni');

        $this->actingAs($creator)->post(route('cabor.surat.store'), [
            'perihal' => 'Dokumen arsip cabang satu',
            'jenis_surat' => 'lpj',
            'tanggal_surat' => now()->toDateString(),
            'file' => UploadedFile::fake()->create('arsip.pdf', 20, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $surat = Surat::query()->where('perihal', 'Dokumen arsip cabang satu')->firstOrFail();
        $surat->update(['in_document_archive' => true]);

        $this->get(route('arsip-dokumen.index'))
            ->assertSee('Cabang Arsip Satu')->assertSee('Laporan Pertanggungjawaban (LPJ)')
            ->assertSee('Dokumen arsip cabang satu')->assertSee('arsip.pdf');
        $this->actingAs($other)->get(route('arsip-dokumen.index'))->assertDontSee('Dokumen arsip cabang satu');
        $this->get(route('cabor.surat.file', [$surat, 'asli']))->assertNotFound();
        $this->actingAs($staff)->get(route('arsip-dokumen.index'))->assertDontSee('Dokumen arsip cabang satu');
        $this->get(route('staff.surat.file', [$surat, 'asli']))->assertNotFound();

        $this->actingAs($creator)->post(route('cabor.surat.submit', $surat))->assertSessionHasNoErrors();
        $this->actingAs($staff)->get(route('arsip-dokumen.index'))->assertSee('Dokumen arsip cabang satu');
        $this->get(route('staff.surat.file', [$surat, 'asli']))->assertDownload('arsip.pdf');
        $this->actingAs($ketua)->get(route('arsip-dokumen.index'))->assertDontSee('Dokumen arsip cabang satu');
        $this->actingAs($staff)->post(route('staff.surat.teruskan', $surat), [])->assertSessionHasNoErrors();
        $this->actingAs($ketua)->get(route('arsip-dokumen.index'))->assertSee('Dokumen arsip cabang satu');
        $this->actingAs($secretary)->get(route('arsip-dokumen.index'))->assertSee('Dokumen arsip cabang satu');
        $this->get(route('sekretaris.surat.file', [$surat, 'asli']))->assertDownload('arsip.pdf');

        $surat->update(['in_document_archive' => false]);
        $this->get(route('arsip-dokumen.index'))->assertDontSee('Dokumen arsip cabang satu');
    }

    public function test_archived_letter_tracks_category_replacement_and_deletion(): void
    {
        $cabor = $this->cabor('Cabang Arsip Pembaruan');
        $user = $this->userWithRole('admin_cabor', $cabor);
        $data = [
            'perihal' => 'Surat yang diperbarui',
            'jenis_surat' => 'lpj',
            'tanggal_surat' => now()->toDateString(),
        ];
        $this->actingAs($user)->post(route('cabor.surat.store'), $data + [
            'file' => UploadedFile::fake()->create('awal.pdf', 20, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $surat = Surat::query()->where('perihal', $data['perihal'])->firstOrFail();
        $surat->update(['in_document_archive' => true]);
        $oldPath = $surat->file_path;

        $this->put(route('cabor.surat.update', $surat), array_merge($data, [
            'jenis_surat' => 'peminjaman',
            'file' => UploadedFile::fake()->create('pengganti.pdf', 20, 'application/pdf'),
        ]))->assertSessionHasNoErrors();
        $surat->refresh();
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($surat->file_path);
        $this->get(route('arsip-dokumen.index'))
            ->assertSee('Surat Peminjaman')
            ->assertSee('pengganti.pdf')
            ->assertDontSee('awal.pdf');

        $path = $surat->file_path;
        $this->delete(route('cabor.surat.destroy', $surat))->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($path);
        $this->get(route('arsip-dokumen.index'))->assertDontSee('Surat yang diperbarui');
    }

    public function test_letter_files_are_saved_manually_as_protected_snapshots(): void
    {
        $cabor = $this->cabor('Arsip Manual');
        $otherCabor = $this->cabor('Arsip Cabang Lain');
        $creator = $this->userWithRole('admin_cabor', $cabor);
        $other = $this->userWithRole('admin_cabor', $otherCabor);
        $staff = $this->userWithRole('staff_koni');
        $ketua = $this->userWithRole('ketua_koni');
        $folder = DocumentFolder::create(['name' => 'Surat pilihan', 'created_by' => $creator->id]);
        $data = ['perihal' => 'Surat manual rahasia', 'jenis_surat' => 'lpj', 'tanggal_surat' => now()->toDateString()];
        $this->actingAs($creator)->post(route('cabor.surat.store'), $data + [
            'file' => UploadedFile::fake()->createWithContent('awal.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertSessionHasNoErrors();
        $surat = Surat::query()->where('perihal', $data['perihal'])->firstOrFail();
        $this->get(route('arsip-dokumen.index'))->assertDontSee('Surat manual rahasia');
        $this->get(route('cabor.surat.show', $surat))->assertSee('Simpan di Folder')->assertSee('Buka')->assertSee('Unduh');
        $this->get(route('arsip-dokumen.surat.preview', [$surat, 'asli']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->post(route('arsip-dokumen.surat.store', [$surat, 'asli']), ['folder_id' => $folder->id])->assertSessionHasNoErrors();
        $document = StoredDocument::query()->where('is_surat_archive', true)->firstOrFail();
        $this->get(route('arsip-dokumen.index', ['folder_id' => $folder->id]))->assertSee('awal.pdf');
        $this->get(route('arsip-dokumen.documents.download', $document))->assertDownload('awal.pdf');
        $this->actingAs($other)->get(route('arsip-dokumen.documents.download', $document))->assertNotFound();
        $this->get(route('arsip-dokumen.documents.preview', $document))->assertNotFound();
        $this->delete(route('arsip-dokumen.documents.destroy', $document))->assertNotFound();
        $this->post(route('arsip-dokumen.surat.store', [$surat, 'asli']), ['folder_id' => $folder->id])->assertNotFound();
        $this->actingAs($staff)->get(route('arsip-dokumen.documents.download', $document))->assertNotFound();

        $this->actingAs($creator)->post(route('cabor.surat.submit', $surat))->assertSessionHasNoErrors();
        $this->actingAs($staff)->get(route('arsip-dokumen.documents.download', $document))->assertDownload('awal.pdf');
        $this->actingAs($ketua)->get(route('arsip-dokumen.documents.download', $document))->assertNotFound();
        $this->actingAs($staff)->post(route('staff.surat.teruskan', $surat), [])->assertSessionHasNoErrors();
        $this->actingAs($ketua)->get(route('arsip-dokumen.documents.download', $document))->assertDownload('awal.pdf');
    }

    public function test_archived_snapshot_survives_original_replacement_and_deletion(): void
    {
        $cabor = $this->cabor('Arsip Salinan');
        $creator = $this->userWithRole('admin_cabor', $cabor);
        $other = $this->userWithRole('admin_cabor', $this->cabor('Arsip Salinan Lain'));
        $staff = $this->userWithRole('staff_koni');
        $folder = DocumentFolder::create(['name' => 'Salinan', 'created_by' => $creator->id]);
        $data = ['perihal' => 'Salinan tetap', 'jenis_surat' => 'lpj', 'tanggal_surat' => now()->toDateString()];
        $this->actingAs($creator)->post(route('cabor.surat.store'), $data + [
            'file' => UploadedFile::fake()->createWithContent('awal.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertSessionHasNoErrors();
        $surat = Surat::query()->where('perihal', $data['perihal'])->firstOrFail();
        $this->post(route('arsip-dokumen.surat.store', [$surat, 'asli']), ['folder_id' => $folder->id])->assertSessionHasNoErrors();
        $document = StoredDocument::query()->where('is_surat_archive', true)->firstOrFail();
        $surat->update(['status' => Surat::STATUS_REVISI]);
        $this->actingAs($staff)->get(route('arsip-dokumen.documents.download', $document))->assertDownload('awal.pdf');
        $this->actingAs($creator);
        $this->put(route('cabor.surat.update', $surat), $data + [
            'file' => UploadedFile::fake()->createWithContent('baru.pdf', "%PDF-1.5\n%%EOF"),
        ])->assertSessionHasNoErrors();
        $this->delete(route('cabor.surat.destroy', $surat))->assertSessionHasNoErrors();
        $this->assertSame("%PDF-1.4\n%%EOF", Storage::disk('local')->get($document->file_path));
        $this->get(route('arsip-dokumen.documents.download', $document))->assertDownload('awal.pdf');
        $this->actingAs($other)->get(route('arsip-dokumen.documents.download', $document))->assertNotFound();
        $this->actingAs($staff)->get(route('arsip-dokumen.documents.download', $document))->assertNotFound();
    }

    public function test_staff_can_create_a_linked_reply_and_cannot_review_their_own_submission(): void
    {
        ProfilKoni::current()->update(['letter_editor_enabled' => true]);
        $cabor = $this->cabor('Cabor Balasan Uji');
        $adminCabor = $this->userWithRole('admin_cabor', $cabor);
        $staff = $this->userWithRole('staff_koni');
        $original = $this->createAndSubmitSurat($adminCabor, 'Surat asal untuk balasan');

        $this->actingAs($staff)
            ->post(route('staff.surat.reply.store', $original), [
                'perihal' => 'Balasan surat asal untuk balasan',
                'tanggal_surat' => now()->toDateString(),
                'penerima_nama' => 'Admin Cabor',
                'body_html' => '<p>Jawaban resmi atas surat tersebut.</p>',
                'submit' => '1',
            ])
            ->assertRedirect(route('staff.surat.show', Surat::query()->where('perihal', 'Balasan surat asal untuk balasan')->firstOrFail()));

        $reply = Surat::query()->where('perihal', 'Balasan surat asal untuk balasan')->firstOrFail();
        $this->assertSame('balasan', $reply->jenis_surat);
        $this->assertSame($original->id, $reply->reply_to_surat_id);
        $this->assertSame(Surat::STATUS_DIAJUKAN, $reply->status);

        $this->actingAs($staff)
            ->post(route('staff.surat.teruskan', $reply), ['catatan_staff' => 'Pemeriksaan mandiri tidak diizinkan.'])
            ->assertForbidden();

        $this->assertSame(Surat::STATUS_DIAJUKAN, $reply->refresh()->status);
    }

    public function test_staff_and_admin_can_manage_templates_while_admin_cabor_only_sees_active_templates(): void
    {
        $cabor = $this->cabor('Voli Template Uji');
        $adminCabor = $this->userWithRole('admin_cabor', $cabor);
        $staff = $this->userWithRole('staff_koni');
        $admin = $this->userWithRole('admin_koni');

        $active = TemplateSurat::create([
            'judul' => 'Template Surat Aktif',
            'deskripsi' => 'Template yang boleh diunduh.',
            'file_path' => 'template-surat/aktif.pdf',
            'file_original_name' => 'aktif.pdf',
            'uploaded_by' => $staff->id,
            'is_active' => true,
        ]);
        $inactive = TemplateSurat::create([
            'judul' => 'Template Surat Nonaktif',
            'deskripsi' => 'Template arsip.',
            'file_path' => 'template-surat/nonaktif.pdf',
            'file_original_name' => 'nonaktif.pdf',
            'uploaded_by' => $admin->id,
            'is_active' => false,
        ]);
        Storage::disk('local')->put($active->file_path, 'active');
        Storage::disk('local')->put($inactive->file_path, 'inactive');

        $this->actingAs($adminCabor)
            ->get(route('cabor.templates.index'))
            ->assertOk()
            ->assertSee('Template Surat Aktif')
            ->assertDontSee('Template Surat Nonaktif');

        $this->actingAs($staff)
            ->get(route('staff.templates.index'))
            ->assertOk()
            ->assertSee('Template Surat Aktif')
            ->assertSee('Template Surat Nonaktif');

        $this->actingAs($admin)
            ->post(route('admin.templates.store'), [
                'judul' => 'Template Baru dari Admin',
                'deskripsi' => 'Format surat baru.',
                'file' => UploadedFile::fake()->create('template-baru.pdf', 20, 'application/pdf'),
            ])
            ->assertRedirect(route('admin.templates.index'));

        $this->assertDatabaseHas('template_surats', [
            'judul' => 'Template Baru dari Admin',
            'uploaded_by' => $admin->id,
            'is_active' => true,
        ]);
    }
}
