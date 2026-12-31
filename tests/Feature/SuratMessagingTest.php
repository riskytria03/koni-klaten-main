<?php

namespace Tests\Feature;

use App\Models\CabangOlahraga;
use App\Models\DocumentFolder;
use App\Models\StoredDocument;
use App\Models\Surat;
use App\Models\SuratMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SuratMessagingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin_koni', 'ketua_koni', 'sekretaris_koni', 'staff_koni', 'admin_cabor', 'pengurus', 'atlet', 'pelatih'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Storage::fake('local');
    }

    private function user(string $role, ?CabangOlahraga $cabor = null): User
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

    private function surat(CabangOlahraga $cabor, User $creator, User $staff): Surat
    {
        $path = 'surat/original/surat-pesan-uji.pdf';
        Storage::disk('local')->put($path, 'dokumen asli');

        return Surat::create([
            'cabang_olahraga_id' => $cabor->id,
            'created_by' => $creator->id,
            'staff_id' => $staff->id,
            'perihal' => 'Disposisi dan balasan surat uji',
            'jenis_surat' => 'permohonan',
            'tanggal_surat' => now()->toDateString(),
            'file_path' => $path,
            'file_original_name' => 'surat-asli.pdf',
            'status' => Surat::STATUS_MENUNGGU_PENYAMPAIAN,
            'keputusan_admin' => 'diterima',
            'admin_koni_id' => $this->user('ketua_koni')->id,
            'decision_by_role' => 'ketua_koni',
            'diteruskan_at' => now(),
            'diputuskan_at' => now(),
        ]);
    }

    public function test_staff_disposition_notifies_every_admin_of_the_receiving_cabor_and_cabor_can_reply_with_file(): void
    {
        $cabor = $this->cabor('Bulutangkis Pesan');
        $otherCabor = $this->cabor('Panahan Pesan');
        $creator = $this->user('admin_cabor', $cabor);
        $secondCaborAdmin = $this->user('admin_cabor', $cabor);
        $unrelatedCaborAdmin = $this->user('admin_cabor', $otherCabor);
        $staff = $this->user('staff_koni');
        $surat = $this->surat($cabor, $creator, $staff);

        $this->actingAs($staff)
            ->post(route('staff.surat.sampaikan', $surat), [
                'catatan_disposisi' => 'Mohon tindak lanjuti hasil keputusan ini.',
                'lampiran_disposisi' => UploadedFile::fake()->create('disposisi.pdf', 20, 'application/pdf'),
            ])
            ->assertRedirect(route('staff.surat.show', $surat));

        $surat->refresh();
        $this->assertSame(Surat::STATUS_DITERIMA, $surat->status);
        $this->assertDatabaseHas('surat_messages', [
            'surat_id' => $surat->id,
            'sender_id' => $staff->id,
            'sender_role' => 'staff_koni',
            'message_type' => SuratMessage::TYPE_DISPOSISI,
            'body' => 'Mohon tindak lanjuti hasil keputusan ini.',
            'attachment_original_name' => 'disposisi.pdf',
        ]);

        $this->assertSame(1, $creator->unreadNotifications()->count());
        $this->assertSame(1, $secondCaborAdmin->unreadNotifications()->count());
        $this->assertSame(0, $unrelatedCaborAdmin->unreadNotifications()->count());

        $this->actingAs($secondCaborAdmin)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSeeText('Disposisi surat dari Staff KONI')
            ->assertSeeText('sudah disampaikan');

        $notification = $secondCaborAdmin->unreadNotifications()->firstOrFail();
        $this->assertSame(route('cabor.surat.show', $surat, false), $notification->data['url']);
        $this->actingAs($secondCaborAdmin)
            ->post(route('notifications.open', $notification->id))
            ->assertRedirect(route('cabor.surat.show', $surat));

        $this->actingAs($secondCaborAdmin)
            ->get(route('messages.index'))
            ->assertOk()
            ->assertSeeText('Pesan Persuratan')
            ->assertSeeText('Mohon tindak lanjuti hasil keputusan ini.');

        $this->actingAs($secondCaborAdmin)
            ->get(route('cabor.surat.show', $surat))
            ->assertOk()
            ->assertSeeText('Pesan dan Disposisi')
            ->assertSeeText('Mohon tindak lanjuti hasil keputusan ini.');

        $this->actingAs($secondCaborAdmin)
            ->post(route('cabor.surat.pesan.store', $surat), [
                'body' => 'Cabor sudah menerima disposisi dan melampirkan surat balasan.',
                'attachment' => UploadedFile::fake()->create('surat-balasan.pdf', 30, 'application/pdf'),
            ])
            ->assertRedirect(route('cabor.surat.show', $surat));

        $message = SuratMessage::query()
            ->where('surat_id', $surat->id)
            ->where('message_type', SuratMessage::TYPE_BALASAN)
            ->firstOrFail();

        $this->assertSame($secondCaborAdmin->id, $message->sender_id);
        $this->assertSame('admin_cabor', $message->sender_role);
        $this->assertSame('Cabor sudah menerima disposisi dan melampirkan surat balasan.', $message->body);
        $this->assertSame(1, $staff->unreadNotifications()->count());

        $this->actingAs($staff)
            ->get(route('staff.surat.pesan.file', [$surat, $message]))
            ->assertOk();

        $this->actingAs($staff)
            ->get(route('messages.index'))
            ->assertOk()
            ->assertSeeText('Cabor sudah menerima disposisi dan melampirkan surat balasan.');

        $this->actingAs($staff)
            ->get(route('staff.surat.show', $surat))
            ->assertOk()
            ->assertSeeText('Cabor sudah menerima disposisi dan melampirkan surat balasan.')
            ->assertSeeText('surat-balasan.pdf');
    }

    public function test_staff_can_send_disposition_to_multiple_selected_internal_recipients(): void
    {
        $cabor = $this->cabor('Voli Pesan Terpilih');
        $creator = $this->user('admin_cabor', $cabor);
        $staff = $this->user('staff_koni');
        $chair = $this->user('ketua_koni');
        $secretary = $this->user('sekretaris_koni');
        $secondCaborAdmin = $this->user('pengurus', $cabor);
        $master = $this->user('admin_koni');
        $athlete = $this->user('atlet');
        $coach = $this->user('pelatih');
        $surat = $this->surat($cabor, $creator, $staff);

        $this->actingAs($staff)->get(route('staff.surat.show', $surat))
            ->assertOk()
            ->assertSeeText('Tujuan Admin')
            ->assertSeeText($chair->name)
            ->assertSeeText($master->name)
            ->assertDontSeeText($athlete->name)
            ->assertDontSeeText($coach->name);

        $this->actingAs($staff)->post(route('staff.surat.sampaikan', $surat), [
            'recipient_ids' => [$chair->id, $secretary->id, $secondCaborAdmin->id],
            'catatan_disposisi' => 'Disposisi khusus untuk admin terpilih.',
        ])->assertRedirect(route('staff.surat.show', $surat))->assertSessionHasNoErrors();

        foreach ([$chair, $secretary, $secondCaborAdmin] as $recipient) {
            $this->assertDatabaseHas('surat_messages', [
                'surat_id' => $surat->id,
                'sender_id' => $staff->id,
                'recipient_id' => $recipient->id,
                'body' => 'Disposisi khusus untuk admin terpilih.',
            ]);
        }
        $this->assertDatabaseMissing('surat_messages', [
            'recipient_id' => $master->id,
            'body' => 'Disposisi khusus untuk admin terpilih.',
        ]);
        $this->assertDatabaseMissing('surat_messages', [
            'recipient_id' => $athlete->id,
            'body' => 'Disposisi khusus untuk admin terpilih.',
        ]);

        $this->actingAs($master)->get(route('messages.index'))->assertOk()
            ->assertDontSeeText('Disposisi khusus untuk admin terpilih.');
        $this->actingAs($chair)->get(route('messages.index'))->assertOk()
            ->assertSeeText('Disposisi khusus untuk admin terpilih.');
        $this->actingAs($secondCaborAdmin)->get(route('messages.index'))->assertOk()
            ->assertSeeText('Disposisi khusus untuk admin terpilih.');
    }

    public function test_pengurus_can_select_any_recipient_but_admin_cabor_is_limited_to_staff(): void
    {
        $cabor = $this->cabor('Voli Tujuan Bebas');
        $adminCabor = $this->user('admin_cabor', $cabor);
        $pengurus = $this->user('pengurus', $cabor);
        $staff = $this->user('staff_koni');
        $chair = $this->user('ketua_koni');
        $surat = $this->surat($cabor, $adminCabor, $staff);
        $surat->update(['status' => Surat::STATUS_DITERIMA]);

        $this->actingAs($adminCabor)->post(route('cabor.surat.pesan.store', $surat), [
            'recipient_ids' => [$chair->id],
            'body' => 'Admin Cabor tidak boleh ke Ketua.',
        ])->assertSessionHasErrors('recipient_ids');

        $this->actingAs($pengurus)->post(route('cabor.surat.pesan.store', $surat), [
            'recipient_ids' => [$staff->id, $chair->id],
            'body' => 'Pengurus memilih Staff dan Ketua.',
        ])->assertRedirect(route('cabor.surat.show', $surat))->assertSessionHasNoErrors();

        foreach ([$staff, $chair] as $recipient) {
            $this->assertDatabaseHas('surat_messages', [
                'surat_id' => $surat->id,
                'sender_id' => $pengurus->id,
                'recipient_id' => $recipient->id,
                'sender_role' => 'pengurus',
                'body' => 'Pengurus memilih Staff dan Ketua.',
            ]);
        }
    }

    public function test_cabor_cannot_read_or_download_messages_from_another_branch(): void
    {
        $ownerCabor = $this->cabor('Voli Pemilik Pesan');
        $otherCabor = $this->cabor('Atletik Bukan Pemilik Pesan');
        $creator = $this->user('admin_cabor', $ownerCabor);
        $staff = $this->user('staff_koni');
        $otherAdmin = $this->user('admin_cabor', $otherCabor);
        $surat = $this->surat($ownerCabor, $creator, $staff);

        $message = $surat->messages()->create([
            'sender_id' => $staff->id,
            'sender_role' => 'staff_koni',
            'message_type' => SuratMessage::TYPE_DISPOSISI,
            'body' => 'Pesan rahasia untuk cabang pemilik.',
        ]);

        $this->actingAs($otherAdmin)
            ->get(route('cabor.surat.show', $surat))
            ->assertNotFound();

        $this->actingAs($otherAdmin)
            ->get(route('cabor.surat.pesan.file', [$surat, $message]))
            ->assertNotFound();
    }

    public function test_message_attachments_can_be_previewed_and_manually_archived(): void
    {
        $cabor = $this->cabor('Arsip Pesan');
        $creator = $this->user('admin_cabor', $cabor);
        $other = $this->user('admin_cabor', $this->cabor('Arsip Pesan Lain'));
        $staff = $this->user('staff_koni');
        $surat = $this->surat($cabor, $creator, $staff);
        $folder = DocumentFolder::create(['name' => 'Lampiran Pesan', 'created_by' => $staff->id]);
        Storage::disk('local')->put('surat/pesan/lampiran.pdf', "%PDF-1.4\n%%EOF");
        $message = $surat->messages()->create([
            'sender_id' => $staff->id,
            'sender_role' => 'staff_koni',
            'message_type' => SuratMessage::TYPE_DISPOSISI,
            'attachment_path' => 'surat/pesan/lampiran.pdf',
            'attachment_original_name' => 'pesan.pdf',
        ]);
        $url = route('arsip-dokumen.surat.preview', [$surat, 'pesan', 'message_id' => $message->id]);
        $this->actingAs($creator)->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->post(route('arsip-dokumen.surat.store', [$surat, 'pesan']), [
            'folder_id' => $folder->id, 'message_id' => $message->id,
        ])->assertSessionHasNoErrors();
        $document = StoredDocument::query()->where('original_name', 'pesan.pdf')->firstOrFail();
        $this->get(route('arsip-dokumen.index', ['folder_id' => $folder->id]))->assertSee('pesan.pdf');
        $this->actingAs($other)->get($url)->assertNotFound();
        $this->get(route('arsip-dokumen.documents.download', $document))->assertNotFound();
        $this->actingAs($staff)->post(route('arsip-dokumen.surat.store', [$surat, 'pesan']), [
            'folder_id' => $folder->id, 'message_id' => 99999,
        ])->assertNotFound();
    }

    public function test_staff_and_leadership_attachments_remain_hidden_from_cabor_until_delivery(): void
    {
        $cabor = $this->cabor('Arsip Keputusan');
        $creator = $this->user('admin_cabor', $cabor);
        $staff = $this->user('staff_koni');
        $surat = $this->surat($cabor, $creator, $staff);
        $folder = DocumentFolder::create(['name' => 'Keputusan surat', 'created_by' => $staff->id]);
        Storage::disk('local')->put('surat/keputusan.pdf', "%PDF-1.4\n%%EOF");
        $surat->update([
            'admin_response_path' => 'surat/keputusan.pdf',
            'admin_response_original_name' => 'keputusan.pdf',
        ]);
        $this->actingAs($creator)->get(route('arsip-dokumen.surat.preview', [$surat, 'balasan']))->assertNotFound();
        $this->post(route('arsip-dokumen.surat.store', [$surat, 'balasan']), ['folder_id' => $folder->id])->assertNotFound();
        $this->actingAs($staff)->post(route('arsip-dokumen.surat.store', [$surat, 'balasan']), ['folder_id' => $folder->id])->assertSessionHasNoErrors();
        $document = StoredDocument::query()->where('original_name', 'keputusan.pdf')->firstOrFail();
        $this->actingAs($creator)->get(route('arsip-dokumen.index'))->assertDontSee('keputusan.pdf');
        $this->get(route('arsip-dokumen.documents.download', $document))->assertNotFound();
        $surat->update(['status' => Surat::STATUS_DITERIMA]);
        $this->get(route('arsip-dokumen.documents.download', $document))->assertDownload('keputusan.pdf');
    }

    public function test_surat_messages_support_unread_read_edit_and_delete(): void
    {
        $cabor = $this->cabor('Voli Status Pesan');
        $creator = $this->user('admin_cabor', $cabor);
        $staff = $this->user('staff_koni');
        $chair = $this->user('ketua_koni');
        $surat = $this->surat($cabor, $creator, $staff);
        $message = $surat->messages()->create([
            'sender_id' => $staff->id,
            'recipient_id' => $chair->id,
            'sender_role' => 'staff_koni',
            'message_type' => SuratMessage::TYPE_DISPOSISI,
            'body' => 'Pesan persuratan awal',
        ]);

        $this->assertNull($message->read_at);

        $this->actingAs($chair)->get(route('admin.persuratan.show', $surat))
            ->assertOk()
            ->assertSeeText('Pesan persuratan awal');
        $message->refresh();
        $this->assertNotNull($message->read_at);

        $this->actingAs($staff)->put(route('surat.pesan.update', $message), [
            'body' => 'Pesan persuratan diedit',
        ])->assertRedirect();
        $message->refresh();
        $this->assertSame('Pesan persuratan diedit', $message->body);
        $this->assertNotNull($message->edited_at);

        $this->actingAs($chair)->delete(route('surat.pesan.destroy', $message))
            ->assertForbidden();
        $this->actingAs($staff)->delete(route('surat.pesan.destroy', $message))
            ->assertRedirect();
        $this->assertSoftDeleted('surat_messages', ['id' => $message->id]);
    }

    public function test_ketua_sekretaris_and_admin_master_can_reply_without_changing_surat_decision_or_status(): void
    {
        $cabor = $this->cabor('Tenis Meja Pesan Pimpinan');
        $creator = $this->user('admin_cabor', $cabor);
        $staff = $this->user('staff_koni');
        $ketua = $this->user('ketua_koni');
        $sekretaris = $this->user('sekretaris_koni');
        $admin = $this->user('admin_koni');
        $surat = $this->surat($cabor, $creator, $staff);
        $originalStatus = $surat->status;
        $originalDecision = $surat->keputusan_admin;

        $this->actingAs($ketua)
            ->get(route('admin.persuratan.show', $surat))
            ->assertOk()
            ->assertSeeText('Balas percakapan sebagai Ketua KONI');

        $this->actingAs($ketua)
            ->post(route('admin.persuratan.pesan.store', $surat), [
                'body' => 'Catatan Ketua untuk tindak lanjut surat.',
            ])
            ->assertRedirect(route('admin.persuratan.show', $surat));

        $this->assertDatabaseHas('surat_messages', [
            'surat_id' => $surat->id,
            'sender_id' => $ketua->id,
            'sender_role' => 'ketua_koni',
            'message_type' => SuratMessage::TYPE_BALASAN,
            'body' => 'Catatan Ketua untuk tindak lanjut surat.',
        ]);

        $this->actingAs($sekretaris)
            ->get(route('sekretaris.surat.show', $surat))
            ->assertOk()
            ->assertSeeText('Balas percakapan sebagai Sekretaris KONI');

        $this->actingAs($sekretaris)
            ->post(route('sekretaris.surat.pesan.store', $surat), [
                'body' => 'Catatan Sekretaris untuk tindak lanjut surat.',
                'attachment' => UploadedFile::fake()->create('catatan-sekretaris.pdf', 20, 'application/pdf'),
            ])
            ->assertRedirect(route('sekretaris.surat.show', $surat));

        $this->assertDatabaseHas('surat_messages', [
            'surat_id' => $surat->id,
            'sender_id' => $sekretaris->id,
            'sender_role' => 'sekretaris_koni',
            'message_type' => SuratMessage::TYPE_BALASAN,
            'body' => 'Catatan Sekretaris untuk tindak lanjut surat.',
            'attachment_original_name' => 'catatan-sekretaris.pdf',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.persuratan.pesan.store', $surat), [
                'recipient_ids' => [$staff->id],
                'body' => 'Catatan Admin Master untuk Staff.',
            ])
            ->assertRedirect(route('admin.persuratan.show', $surat));

        $surat->refresh();
        $this->assertSame($originalStatus, $surat->status);
        $this->assertSame($originalDecision, $surat->keputusan_admin);
        $this->assertDatabaseHas('surat_messages', [
            'surat_id' => $surat->id,
            'sender_id' => $admin->id,
            'recipient_id' => $staff->id,
            'sender_role' => 'admin_koni',
            'message_type' => SuratMessage::TYPE_BALASAN,
            'body' => 'Catatan Admin Master untuk Staff.',
        ]);
        $this->assertSame(3, $surat->messages()->where('message_type', SuratMessage::TYPE_BALASAN)->count());
    }
}
