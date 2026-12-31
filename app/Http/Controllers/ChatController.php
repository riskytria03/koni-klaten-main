<?php

namespace App\Http\Controllers;

use App\Models\CabangOlahraga;
use App\Models\ChatMessage;
use App\Models\DashboardSetting;
use App\Models\User;
use App\Support\WorkflowNotifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ChatController extends Controller
{
    private const ROLES = ['admin_koni', 'staff_koni', 'ketua_koni', 'sekretaris_koni', 'admin_cabor', 'pengurus', 'atlet', 'pelatih'];

    private function eligibleUsers(): Builder
    {
        return User::query()->where('is_active', true)
            ->whereHas('roles', fn (Builder $roles) => $roles->whereIn('name', self::ROLES)->where('guard_name', 'web'));
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $isAdminMaster = $user->hasRole('admin_koni');
        $isAthleteOrCoach = $user->hasAnyRole(['atlet', 'pelatih']);
        $setting = DashboardSetting::current();
        $athleteCoachChatEnabled = (bool) $setting->chat_athlete_coach_enabled;
        abort_if($isAthleteOrCoach && ! $athleteCoachChatEnabled, 403, 'Mode chat Atlet dan Pelatih belum diaktifkan oleh Admin Master.');

        $canBroadcast = $user->hasAnyRole(['admin_koni', 'staff_koni']);
        $contacts = $this->eligibleUsers()
            ->when(! $isAdminMaster && ! $isAthleteOrCoach, fn (Builder $query) => $query->whereHas(
                'roles',
                fn (Builder $roles) => $roles->whereIn('name', ['staff_koni', 'ketua_koni', 'sekretaris_koni', 'admin_cabor', 'pengurus'])->where('guard_name', 'web')
            ))
            ->when($isAthleteOrCoach && $athleteCoachChatEnabled, fn (Builder $query) => $query)
            ->whereKeyNot($user->id)
            ->with(['roles', 'cabangOlahraga'])->orderBy('name')->get();
        $adminContacts = $contacts->filter(fn (User $contact): bool => $contact->hasAnyRole([
            'ketua_koni',
            'sekretaris_koni',
            'admin_cabor',
            'pengurus',
        ]));
        $selectedId = $request->query('with');
        abort_unless($selectedId === null || (is_string($selectedId) && ctype_digit($selectedId)), 422);
        $contact = $selectedId === null ? null : $contacts->firstWhere('id', (int) $selectedId);
        abort_if($selectedId !== null && ! $contact, 404);

        $unreadBySender = ChatMessage::query()
            ->where('recipient_id', $user->id)
            ->whereNull('read_at')
            ->whereIn('sender_id', $contacts->pluck('id'))
            ->selectRaw('sender_id, COUNT(*) as unread_count')
            ->groupBy('sender_id')
            ->pluck('unread_count', 'sender_id');

        if ($contact) {
            ChatMessage::query()
                ->where('sender_id', $contact->id)
                ->where('recipient_id', $user->id)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);
        }

        $messages = $contact ? ChatMessage::query()
            ->where(function (Builder $query) use ($user, $contact): void {
                $query->where('sender_id', $user->id)->where('recipient_id', $contact->id);
            })->orWhere(function (Builder $query) use ($user, $contact): void {
                $query->where('sender_id', $contact->id)->where('recipient_id', $user->id);
            })->latest('id')->paginate(30)->withQueryString() : null;

        $caborIds = $contacts->filter(fn (User $contact): bool => $contact->isCaborManager() && $contact->cabang_olahraga_id !== null)
            ->pluck('cabang_olahraga_id')->unique();
        $cabors = $canBroadcast
            ? CabangOlahraga::query()->whereIn('id', $caborIds)->orderBy('nama')->get(['id', 'nama'])
            : collect();
        $layout = match (true) {
            $user->isCaborManager() => 'layouts.cabor',
            $user->hasAnyRole(['admin_koni', 'ketua_koni']) => 'layouts.admin',
            $user->hasRole('sekretaris_koni') => 'layouts.sekretaris',
            $user->hasRole('pelatih') => 'layouts.pelatih',
            $user->hasRole('atlet') => 'layouts.atlet',
            default => 'layouts.staff',
        };

        return view('messages.chat', compact(
            'layout',
            'contacts',
            'adminContacts',
            'contact',
            'messages',
            'cabors',
            'canBroadcast',
            'isAdminMaster',
            'athleteCoachChatEnabled',
            'unreadBySender',
        ));
    }

    public function updateAthleteCoachMode(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasRole('admin_koni'), 403);

        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
        ]);

        $setting = DashboardSetting::current();
        $setting->update([
            'chat_athlete_coach_enabled' => (bool) $validated['enabled'],
            'updated_by' => $request->user()->id,
        ]);

        return redirect()->route('chat.index')->with(
            'success',
            $validated['enabled']
                ? 'Mode chat Atlet dan Pelatih telah diaktifkan.'
                : 'Mode chat Atlet dan Pelatih telah dinonaktifkan.',
        );
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $isAthleteOrCoach = $user->hasAnyRole(['atlet', 'pelatih']);
        if ($isAthleteOrCoach) {
            abort_unless(
                (bool) DashboardSetting::current()->chat_athlete_coach_enabled,
                403,
                'Mode chat Atlet dan Pelatih belum diaktifkan oleh Admin Master.',
            );
        }
        $canBroadcast = $user->hasAnyRole(['admin_koni', 'staff_koni']);
        $data = $request->validate([
            'mode' => ['required', Rule::in(['users', 'admins', 'cabors', 'all_cabors'])],
            'user_ids' => ['nullable', 'array'],
            'user_ids.*' => ['integer', 'distinct'],
            'admin_ids' => ['nullable', 'array'],
            'admin_ids.*' => ['integer', 'distinct'],
            'cabor_ids' => ['nullable', 'array'],
            'cabor_ids.*' => ['integer', 'distinct'],
            'body' => ['nullable', 'string', 'max:3000', 'required_without:attachment'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:10240', 'required_without:body'],
        ]);

        $mode = $data['mode'];
        $userIds = $data['user_ids'] ?? [];
        $adminIds = $data['admin_ids'] ?? [];
        $caborIds = $data['cabor_ids'] ?? [];
        if ($isAthleteOrCoach && ($mode !== 'users' || count($userIds) !== 1)) {
            abort(403);
        }
        if (! $canBroadcast && ! $isAthleteOrCoach && ($mode !== 'users' || count($userIds) !== 1)) {
            abort(403);
        }

        if ($mode === 'users') {
            $recipients = $this->eligibleUsers()->whereKeyNot($user->id)->whereKey($userIds)->get();
            if ($user->hasRole('staff_koni')) {
                $recipients = $recipients->filter(fn (User $recipient): bool => ! $recipient->hasAnyRole(['atlet', 'pelatih']));
            }
            if ($recipients->count() !== count($userIds) || $recipients->isEmpty()) {
                throw ValidationException::withMessages(['user_ids' => 'Pilih akun penerima aktif yang tersedia.']);
            }
        } elseif ($mode === 'admins') {
            $recipients = $this->eligibleUsers()->whereKeyNot($user->id)->whereKey($adminIds)
                ->whereHas('roles', fn (Builder $roles) => $roles->whereIn('name', [
                    'ketua_koni',
                    'sekretaris_koni',
                    'admin_cabor',
                    'pengurus',
                ])->where('guard_name', 'web'))
                ->get();
            if ($recipients->count() !== count($adminIds) || $recipients->isEmpty()) {
                throw ValidationException::withMessages(['admin_ids' => 'Pilih satu atau beberapa akun admin aktif yang tersedia.']);
            }
        } else {
            if ($mode === 'cabors' && (count($caborIds) === 0 || CabangOlahraga::query()->whereKey($caborIds)->count() !== count($caborIds))) {
                throw ValidationException::withMessages(['cabor_ids' => 'Pilih cabang olahraga yang tersedia.']);
            }
            $recipients = $this->eligibleUsers()->whereKeyNot($user->id)
                ->whereNotNull('cabang_olahraga_id')
                ->whereHas('roles', fn (Builder $roles) => $roles->whereIn('name', ['admin_cabor', 'pengurus'])->where('guard_name', 'web'))
                ->when($mode === 'cabors', fn (Builder $query) => $query->whereIn('cabang_olahraga_id', $caborIds))
                ->get();
            if ($recipients->isEmpty() || ($mode === 'cabors' && $recipients->pluck('cabang_olahraga_id')->unique()->count() !== count($caborIds))) {
                throw ValidationException::withMessages(['cabor_ids' => 'Setiap cabang yang dipilih harus memiliki Admin atau Pengurus aktif.']);
            }
        }

        $body = trim($data['body'] ?? '');
        if ($body === '' && ! $request->hasFile('attachment')) {
            throw ValidationException::withMessages(['body' => 'Isi pesan atau unggah dokumen.']);
        }

        $path = null;
        $originalName = null;
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $path = $file->store('chat', 'local');
            if ($path === false) {
                throw new RuntimeException('Dokumen chat gagal disimpan.');
            }
            $originalName = mb_substr($file->getClientOriginalName(), 0, 255);
        }

        try {
            DB::transaction(function () use ($recipients, $user, $body, $path, $originalName): void {
                foreach ($recipients as $recipient) {
                    ChatMessage::query()->create([
                        'sender_id' => $user->id,
                        'recipient_id' => $recipient->id,
                        'body' => $body !== '' ? $body : null,
                        'attachment_path' => $path,
                        'attachment_original_name' => $originalName,
                    ]);
                    WorkflowNotifier::toUser(
                        $recipient,
                        'Pesan chat baru',
                        $user->name.' mengirim pesan atau dokumen kepada Anda.',
                        route('chat.index', ['with' => $user->id], false),
                        'pesan',
                    );
                }
            });
        } catch (Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }

        $params = $recipients->count() === 1 ? ['with' => $recipients->first()->id] : [];

        return redirect()->route('chat.index', $params)->with('success', 'Pesan berhasil dikirim kepada '.$recipients->count().' penerima.');
    }

    public function download(Request $request, ChatMessage $message): StreamedResponse
    {
        abort_unless(in_array($request->user()->id, [$message->sender_id, $message->recipient_id], true), 404);
        abort_unless($message->attachment_path && Storage::disk('local')->exists($message->attachment_path), 404);

        return Storage::disk('local')->download($message->attachment_path, $message->attachment_original_name);
    }

    public function update(Request $request, ChatMessage $message): RedirectResponse
    {
        abort_unless((int) $message->sender_id === (int) $request->user()->id, 403);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:3000'],
        ]);
        $body = trim($validated['body']);
        if ($body === '') {
            throw ValidationException::withMessages(['body' => 'Isi pesan tidak boleh kosong.']);
        }

        $message->update([
            'body' => $body,
            'edited_at' => now(),
        ]);

        return redirect()->route('chat.index', ['with' => $message->recipient_id])
            ->with('success', 'Pesan berhasil diedit.');
    }

    public function destroy(Request $request, ChatMessage $message): RedirectResponse
    {
        abort_unless((int) $message->sender_id === (int) $request->user()->id, 403);

        $recipientId = $message->recipient_id;
        $message->delete();

        return redirect()->route('chat.index', ['with' => $recipientId])
            ->with('success', 'Pesan berhasil dihapus.');
    }
}
