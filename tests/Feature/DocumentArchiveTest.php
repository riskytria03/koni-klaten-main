<?php

namespace Tests\Feature;

use App\Models\DocumentFolder;
use App\Models\StoredDocument;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DocumentArchiveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public static function internalRoles(): array
    {
        return [
            'admin' => ['admin_koni'],
            'ketua' => ['ketua_koni'],
            'sekretaris' => ['sekretaris_koni'],
            'staff' => ['staff_koni'],
            'admin cabor' => ['admin_cabor'],
        ];
    }

    public static function memberRoles(): array
    {
        return [
            'atlet' => ['atlet'],
            'pelatih' => ['pelatih'],
            'atlet dan pelatih' => ['atlet_pelatih'],
        ];
    }

    #[DataProvider('internalRoles')]
    public function test_internal_roles_can_open_the_shared_archive(string $role): void
    {
        $user = $this->userWithRole($role);

        $this->actingAs($user)
            ->get(route('arsip-dokumen.index'))
            ->assertOk()
            ->assertSee('Arsip Dokumen');
    }

    #[DataProvider('memberRoles')]
    public function test_member_roles_cannot_open_the_internal_archive(string $role): void
    {
        $this->actingAs($this->userWithRole($role))
            ->get(route('arsip-dokumen.index'))
            ->assertForbidden();
    }

    public function test_guest_is_redirected_to_login_from_the_archive(): void
    {
        $this->get(route('arsip-dokumen.index'))
            ->assertRedirect(route('login'));
    }

    public function test_internal_user_can_create_a_folder_upload_a_document_and_download_it(): void
    {
        Storage::fake('local');
        $user = $this->userWithRole('staff_koni');

        $this->actingAs($user)
            ->post(route('arsip-dokumen.folders.store'), ['name' => 'Notulen'])
            ->assertRedirect(route('arsip-dokumen.index'));

        $folder = DocumentFolder::query()->where('name', 'Notulen')->firstOrFail();

        $this->post(route('arsip-dokumen.documents.store'), [
            'folder_id' => $folder->id,
            'description' => 'Catatan rapat pengurus',
            'file' => UploadedFile::fake()->create('rapat.pdf', 32, 'application/pdf'),
        ])->assertRedirect(route('arsip-dokumen.index', ['folder_id' => $folder->id]));

        $document = StoredDocument::query()->firstOrFail();

        $this->assertModelExists($document);
        $this->assertSame($folder->id, $document->folder_id);
        Storage::disk('local')->assertExists($document->file_path);

        $this->get(route('arsip-dokumen.documents.download', $document))
            ->assertDownload('rapat.pdf');
    }

    public function test_document_can_be_uploaded_while_creating_a_new_folder(): void
    {
        Storage::fake('local');
        $user = $this->userWithRole('admin_koni');

        $this->actingAs($user)
            ->post(route('arsip-dokumen.documents.store'), [
                'folder_id' => '__new',
                'new_folder_name' => 'Keputusan Rapat',
                'description' => 'Dokumen hasil rapat',
                'file' => UploadedFile::fake()->create('keputusan.pdf', 32, 'application/pdf'),
            ])
            ->assertSessionHas('success', 'Dokumen berhasil disimpan.');

        $folder = DocumentFolder::query()->where('name', 'Keputusan Rapat')->firstOrFail();
        $document = StoredDocument::query()->firstOrFail();

        $this->assertSame($folder->id, $document->folder_id);
        Storage::disk('local')->assertExists($document->file_path);
    }

    public function test_internal_user_can_preview_pdf_and_image_inline(): void
    {
        Storage::fake('local');
        $user = $this->userWithRole('staff_koni');
        $folder = DocumentFolder::query()->create(['name' => 'Arsip', 'created_by' => $user->id]);
        $files = [
            ['rapat.pdf', 'application/pdf', "%PDF-1.4\n%%EOF"],
            ['foto.png', 'image/png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=')],
        ];

        foreach ($files as [$name, $mime, $contents]) {
            $path = 'arsip-dokumen/'.$name;
            Storage::disk('local')->put($path, $contents);
            $document = StoredDocument::query()->create([
                'folder_id' => $folder->id,
                'uploaded_by' => $user->id,
                'original_name' => $name,
                'file_path' => $path,
                'mime_type' => $mime,
                'file_size' => strlen($contents),
            ]);

            $this->actingAs($user)->get(route('arsip-dokumen.documents.preview', $document))
                ->assertOk()
                ->assertHeader('Content-Type', $mime)
                ->assertHeader('Content-Disposition', 'inline; filename='.$name)
                ->assertHeader('Cache-Control', 'no-store, private');
        }
    }

    public function test_preview_rejects_non_previewable_content_even_if_record_claims_pdf(): void
    {
        Storage::fake('local');
        $user = $this->userWithRole('admin_koni');
        $folder = DocumentFolder::query()->create(['name' => 'Arsip', 'created_by' => $user->id]);
        Storage::disk('local')->put('arsip-dokumen/file.pdf', '<html>not a PDF</html>');
        $document = StoredDocument::query()->create([
            'folder_id' => $folder->id,
            'uploaded_by' => $user->id,
            'original_name' => 'file.pdf',
            'file_path' => 'arsip-dokumen/file.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 22,
        ]);

        $this->actingAs($user)->get(route('arsip-dokumen.documents.preview', $document))
            ->assertStatus(415);
    }

    public function test_preview_requires_an_internal_role_and_an_existing_file(): void
    {
        Storage::fake('local');
        $admin = $this->userWithRole('admin_koni');
        $folder = DocumentFolder::query()->create(['name' => 'Arsip', 'created_by' => $admin->id]);
        $document = StoredDocument::query()->create([
            'folder_id' => $folder->id,
            'uploaded_by' => $admin->id,
            'original_name' => 'hilang.pdf',
            'file_path' => 'arsip-dokumen/hilang.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 100,
        ]);
        $url = route('arsip-dokumen.documents.preview', $document);

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($this->userWithRole('atlet'))->get($url)->assertForbidden();
        $this->actingAs($admin)->get($url)->assertNotFound();
    }

    public function test_search_and_folder_filter_only_show_matching_documents_and_escape_descriptions(): void
    {
        $user = $this->userWithRole('admin_koni');
        $folder = DocumentFolder::query()->create([
            'name' => 'Rapat Pengurus <script>alert(1)</script>',
            'created_by' => $user->id,
        ]);
        $otherFolder = DocumentFolder::query()->create([
            'name' => 'Anggaran',
            'created_by' => $user->id,
        ]);
        StoredDocument::query()->create([
            'folder_id' => $folder->id,
            'uploaded_by' => $user->id,
            'original_name' => 'notulen-rapat.pdf',
            'description' => '<script>alert(1)</script>',
            'file_path' => 'arsip-dokumen/notulen-rapat.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 100,
        ]);
        StoredDocument::query()->create([
            'folder_id' => $otherFolder->id,
            'uploaded_by' => $user->id,
            'original_name' => 'rencana-anggaran.xlsx',
            'description' => 'Dokumen anggaran',
            'file_path' => 'arsip-dokumen/rencana-anggaran.xlsx',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'file_size' => 100,
        ]);

        $this->actingAs($user)
            ->get(route('arsip-dokumen.index', ['q' => 'notulen', 'folder_id' => $folder->id]))
            ->assertOk()
            ->assertSee('notulen-rapat.pdf')
            ->assertDontSee('rencana-anggaran.xlsx')
            ->assertSee('<script>alert(1)</script>')
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_folder_with_documents_cannot_be_deleted(): void
    {
        $user = $this->userWithRole('admin_koni');
        $folder = DocumentFolder::query()->create([
            'name' => 'Dokumen Keputusan',
            'created_by' => $user->id,
        ]);
        StoredDocument::query()->create([
            'folder_id' => $folder->id,
            'uploaded_by' => $user->id,
            'original_name' => 'keputusan.pdf',
            'file_path' => 'arsip-dokumen/keputusan.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 100,
        ]);

        $this->actingAs($user)
            ->delete(route('arsip-dokumen.folders.destroy', $folder))
            ->assertRedirect(route('arsip-dokumen.index', ['folder_id' => $folder->id]))
            ->assertSessionHas('error', 'Folder tidak dapat dihapus selama masih berisi dokumen.');

        $this->assertModelExists($folder);
    }

    public function test_unsupported_document_type_is_rejected_without_storing_a_record(): void
    {
        Storage::fake('local');
        $user = $this->userWithRole('admin_koni');
        $folder = DocumentFolder::query()->create([
            'name' => 'Surat',
            'created_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->post(route('arsip-dokumen.documents.store'), [
                'folder_id' => $folder->id,
                'file' => UploadedFile::fake()->create('program.exe', 20, 'application/octet-stream'),
            ])
            ->assertInvalid(['file']);

        $this->assertDatabaseCount('stored_documents', 0);
        Storage::disk('local')->assertEmpty();
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }
}
