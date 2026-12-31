<?php

namespace Tests\Feature;

use App\Models\CabangOlahraga;
use App\Models\ChatMessage;
use App\Models\DashboardSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ChatMessagingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin_koni', 'staff_koni', 'ketua_koni', 'sekretaris_koni', 'admin_cabor', 'pengurus', 'atlet', 'pelatih'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function user(string $role, ?CabangOlahraga $cabor = null): User
    {
        $user = User::factory()->create(['is_active' => true, 'cabang_olahraga_id' => $cabor?->id]);
        $user->assignRole($role);

        return $user;
    }

    private function cabor(string $name): CabangOlahraga
    {
        return CabangOlahraga::create(['nama' => $name, 'status' => 'aktif']);
    }

    public function test_all_management_roles_can_open_private_chat_but_atlet_and_pelatih_cannot(): void
    {
        foreach (['admin_koni', 'staff_koni', 'ketua_koni', 'sekretaris_koni', 'admin_cabor', 'pengurus'] as $role) {
            $user = $this->user($role, in_array($role, ['admin_cabor', 'pengurus'], true) ? $this->cabor($role) : null);
            $this->actingAs($user)->get(route('chat.index'))->assertOk()->assertSeeText('Chat Pribadi');
        }

        foreach (['atlet', 'pelatih'] as $role) {
            $this->actingAs($this->user($role))->get(route('chat.index'))->assertForbidden();
        }
    }

    public function test_admin_master_can_enable_athlete_and_coach_chat_to_all_accounts(): void
    {
        $master = $this->user('admin_koni');
        $athlete = $this->user('atlet');
        $coach = $this->user('pelatih');
        $staff = $this->user('staff_koni');
        $chair = $this->user('ketua_koni');

        $this->actingAs($athlete)->get(route('chat.index'))->assertForbidden();

        $this->actingAs($master)->post(route('chat.mode-athlete-coach'), [
            'enabled' => '1',
        ])->assertRedirect(route('chat.index'))->assertSessionHasNoErrors();

        $this->assertTrue(DashboardSetting::current()->chat_athlete_coach_enabled);
        $this->actingAs($athlete)->get(route('chat.index'))
            ->assertOk()
            ->assertSeeText('Chat Pribadi')
            ->assertSeeText($coach->name)
            ->assertSeeText($staff->name)
            ->assertSeeText($chair->name);

        $this->actingAs($athlete)->post(route('chat.store'), [
            'mode' => 'users',
            'user_ids' => [$staff->id],
            'body' => 'Pesan atlet saat mode aktif.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('chat_messages', [
            'sender_id' => $athlete->id,
            'recipient_id' => $staff->id,
            'body' => 'Pesan atlet saat mode aktif.',
        ]);

        $this->actingAs($master)->post(route('chat.mode-athlete-coach'), [
            'enabled' => '0',
        ])->assertRedirect(route('chat.index'))->assertSessionHasNoErrors();

        $this->assertFalse(DashboardSetting::current()->chat_athlete_coach_enabled);
        $this->actingAs($coach)->get(route('chat.index'))->assertForbidden();
    }

    public function test_staff_can_send_one_document_to_all_cabor_as_separate_private_messages(): void
    {
        Storage::fake('local');
        $staff = $this->user('staff_koni');
        $first = $this->user('admin_cabor', $this->cabor('Renang'));
        $second = $this->user('pengurus', $this->cabor('Voli'));
        $chair = $this->user('ketua_koni');

        $this->actingAs($staff)->post(route('chat.store'), [
            'mode' => 'all_cabors',
            'body' => 'Pengumuman untuk seluruh cabor.',
            'attachment' => UploadedFile::fake()->create('jadwal.pdf', 20, 'application/pdf'),
        ])->assertRedirect(route('chat.index'))->assertSessionHasNoErrors();

        $this->assertDatabaseCount('chat_messages', 2);
        $message = ChatMessage::query()->where('recipient_id', $first->id)->firstOrFail();
        $otherMessage = ChatMessage::query()->where('recipient_id', $second->id)->firstOrFail();
        $this->assertSame($staff->id, $message->sender_id);
        $this->assertSame('Pengumuman untuk seluruh cabor.', $message->body);
        $this->assertSame($message->attachment_path, $otherMessage->attachment_path);
        Storage::disk('local')->assertExists($message->attachment_path);
        $this->assertSame(1, $first->unreadNotifications()->count());
        $this->assertSame(1, $second->unreadNotifications()->count());
        $this->assertSame(0, $chair->unreadNotifications()->count());

        $this->actingAs($first)->get(route('chat.index', ['with' => $staff->id]))
            ->assertOk()->assertSeeText('Pengumuman untuk seluruh cabor.');
        $this->get(route('chat.download', $message))->assertDownload('jadwal.pdf');
        $this->get(route('chat.download', $otherMessage))->assertNotFound();
        $this->actingAs($staff)->get(route('chat.download', $message))->assertDownload('jadwal.pdf');
        $this->actingAs($chair)->get(route('chat.download', $message))->assertNotFound();
    }

    public function test_master_can_select_cabors_or_individual_accounts_for_broadcast(): void
    {
        $admin = $this->user('admin_koni');
        $cabor = $this->cabor('Atletik');
        $first = $this->user('admin_cabor', $cabor);
        $second = $this->user('pengurus', $cabor);
        $other = $this->user('admin_cabor', $this->cabor('Tenis'));
        $chair = $this->user('ketua_koni');
        $secretary = $this->user('sekretaris_koni');

        $this->actingAs($admin)->post(route('chat.store'), [
            'mode' => 'cabors', 'cabor_ids' => [$cabor->id], 'body' => 'Hanya cabang terpilih',
        ])->assertRedirect()->assertSessionHasNoErrors();

        foreach ([$first, $second] as $recipient) {
            $this->assertDatabaseHas('chat_messages', ['sender_id' => $admin->id, 'recipient_id' => $recipient->id, 'body' => 'Hanya cabang terpilih']);
        }
        $this->assertDatabaseMissing('chat_messages', ['recipient_id' => $other->id, 'body' => 'Hanya cabang terpilih']);

        $this->actingAs($admin)->post(route('chat.store'), [
            'mode' => 'users', 'user_ids' => [$chair->id, $secretary->id], 'body' => 'Pesan pimpinan',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('chat_messages', ['recipient_id' => $chair->id, 'body' => 'Pesan pimpinan']);
        $this->assertDatabaseHas('chat_messages', ['recipient_id' => $secretary->id, 'body' => 'Pesan pimpinan']);
        $this->assertDatabaseMissing('chat_messages', ['recipient_id' => $first->id, 'body' => 'Pesan pimpinan']);
    }

    public function test_staff_can_send_to_multiple_selected_admins_without_athletes_or_coaches(): void
    {
        $staff = $this->user('staff_koni');
        $firstAdmin = $this->user('admin_cabor', $this->cabor('Renang'));
        $secondAdmin = $this->user('pengurus', $this->cabor('Voli'));
        $master = $this->user('admin_koni');
        $chair = $this->user('ketua_koni');
        $athlete = $this->user('atlet');
        $coach = $this->user('pelatih');

        $this->actingAs($staff)->get(route('chat.index'))
            ->assertOk()
            ->assertSeeText('Admin terpilih')
            ->assertSeeText('Cari nama atau username')
            ->assertSeeText('Cari nama atau username Admin')
            ->assertSeeText('Cari nama atau username akun')
            ->assertSeeText($firstAdmin->name)
            ->assertDontSeeText($athlete->name)
            ->assertDontSeeText($coach->name)
            ->assertViewHas('adminContacts', function ($admins) use ($master, $firstAdmin, $secondAdmin, $chair): bool {
                $ids = $admins->pluck('id')->all();

                return in_array($firstAdmin->id, $ids, true)
                    && in_array($secondAdmin->id, $ids, true)
                    && in_array($chair->id, $ids, true)
                    && ! in_array($master->id, $ids, true);
            });

        $this->actingAs($staff)->post(route('chat.store'), [
            'mode' => 'admins',
            'admin_ids' => [$master->id],
            'body' => 'Pesan tidak boleh ditujukan ke Admin Master.',
        ])->assertSessionHasErrors('admin_ids');
        $this->assertDatabaseMissing('chat_messages', ['body' => 'Pesan tidak boleh ditujukan ke Admin Master.']);

        $this->actingAs($staff)->post(route('chat.store'), [
            'mode' => 'admins',
            'admin_ids' => [$firstAdmin->id, $secondAdmin->id, $chair->id],
            'body' => 'Disposisi untuk beberapa admin.',
        ])->assertRedirect(route('chat.index'))->assertSessionHasNoErrors();

        foreach ([$firstAdmin, $secondAdmin, $chair] as $recipient) {
            $this->assertDatabaseHas('chat_messages', [
                'sender_id' => $staff->id,
                'recipient_id' => $recipient->id,
                'body' => 'Disposisi untuk beberapa admin.',
            ]);
        }
        $this->assertDatabaseMissing('chat_messages', ['recipient_id' => $master->id]);
        $this->assertDatabaseMissing('chat_messages', ['recipient_id' => $athlete->id]);
        $this->assertDatabaseMissing('chat_messages', ['recipient_id' => $coach->id]);
    }

    public function test_cabor_can_reply_privately_with_a_document_but_cannot_broadcast(): void
    {
        Storage::fake('local');
        $cabor = $this->user('admin_cabor', $this->cabor('Sepak Bola'));
        $staff = $this->user('staff_koni');
        $chair = $this->user('ketua_koni');

        $this->actingAs($cabor)->post(route('chat.store'), [
            'mode' => 'users', 'user_ids' => [$staff->id],
            'attachment' => UploadedFile::fake()->create('balasan.pdf', 10, 'application/pdf'),
        ])->assertRedirect(route('chat.index', ['with' => $staff->id]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('chat_messages', [
            'sender_id' => $cabor->id, 'recipient_id' => $staff->id, 'attachment_original_name' => 'balasan.pdf',
        ]);
        $this->actingAs($staff)->get(route('chat.index', ['with' => $cabor->id]))->assertOk()->assertSeeText('balasan.pdf');
        $this->actingAs($cabor)->post(route('chat.store'), [
            'mode' => 'users', 'user_ids' => [$staff->id, $chair->id], 'body' => 'Tidak boleh massal',
        ])->assertForbidden();
        $this->assertDatabaseMissing('chat_messages', ['body' => 'Tidak boleh massal']);
    }

    public function test_invalid_inactive_or_unauthorized_recipients_are_rejected(): void
    {
        $staff = $this->user('staff_koni');
        $athlete = $this->user('atlet');
        $inactive = $this->user('ketua_koni');
        $inactive->update(['is_active' => false]);

        foreach ([$athlete, $inactive, $staff] as $recipient) {
            $this->actingAs($staff)->post(route('chat.store'), [
                'mode' => 'users', 'user_ids' => [$recipient->id], 'body' => 'Tidak terkirim',
            ])->assertSessionHasErrors('user_ids');
        }
        $this->actingAs($staff)->post(route('chat.store'), [
            'mode' => 'all_cabors', 'body' => ' ',
        ])->assertSessionHasErrors();
        $this->assertDatabaseCount('chat_messages', 0);
    }

    public function test_chat_supports_unread_badges_read_receipts_edit_and_delete(): void
    {
        $sender = $this->user('staff_koni');
        $recipient = $this->user('admin_cabor', $this->cabor('Voli Chat'));

        $this->actingAs($sender)->post(route('chat.store'), [
            'mode' => 'users',
            'user_ids' => [$recipient->id],
            'body' => 'Pesan awal',
        ])->assertSessionHasNoErrors();

        $message = ChatMessage::query()->firstOrFail();
        $this->assertNull($message->read_at);
        $this->actingAs($recipient)->get(route('chat.index', ['with' => $sender->id]))
            ->assertOk()
            ->assertSeeText('Pesan awal');

        $message->refresh();
        $this->assertNotNull($message->read_at);

        $this->actingAs($sender)->put(route('chat.update', $message), [
            'body' => 'Pesan sudah diedit',
        ])->assertRedirect(route('chat.index', ['with' => $recipient->id]));

        $message->refresh();
        $this->assertSame('Pesan sudah diedit', $message->body);
        $this->assertNotNull($message->edited_at);

        $this->actingAs($recipient)->delete(route('chat.destroy', $message))
            ->assertForbidden();

        $this->actingAs($sender)->delete(route('chat.destroy', $message))
            ->assertRedirect(route('chat.index', ['with' => $recipient->id]));
        $this->assertSoftDeleted('chat_messages', ['id' => $message->id]);
    }

    public function test_chat_rejects_empty_content_and_unsupported_attachments(): void
    {
        Storage::fake('local');
        $staff = $this->user('staff_koni');
        $chair = $this->user('ketua_koni');

        $this->actingAs($staff)->post(route('chat.store'), [
            'mode' => 'users', 'user_ids' => [$chair->id], 'body' => ' ',
        ])->assertSessionHasErrors();
        $this->post(route('chat.store'), [
            'mode' => 'users', 'user_ids' => [$chair->id],
            'attachment' => UploadedFile::fake()->create('program.exe', 10, 'application/octet-stream'),
        ])->assertSessionHasErrors('attachment');
        $this->assertDatabaseCount('chat_messages', 0);
        $this->assertSame(0, $chair->unreadNotifications()->count());
    }
}
