<?php

namespace App\Http\Controllers;

use App\Models\CabangOlahraga;
use App\Models\ChatMessage;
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
    private const ROLES = ['admin_koni', 'staff_koni', 'ketua_koni', 'sekretaris_koni', 'admin_cabor', 'pengurus'];

    private function eligibleUsers(): Builder
    {
        return User::query()->where('is_active', true)
            ->whereHas('roles', fn (Builder $roles) => $roles->whereIn('name', self::ROLES)->where('guard_name', 'web'));
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $canBroadcast = $user->hasAnyRole(['admin_koni', 'staff_koni']);
        $contacts = $this->eligibleUsers()->whereKeyNot($user->id)
            ->with(['roles', 'cabangOlahraga'])->orderBy('name')->get();
        $selectedId = $request->query('with');
        abort_unless($selectedId === null || (is_string($selectedId) && ctype_digit($selectedId)), 422);
        $contact = $selectedId === null ? null : $contacts->firstWhere('id', (int) $selectedId);
        abort_if($selectedId !== null && ! $contact, 404);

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
            default => 'layouts.staff',
        };

        return view('messages.chat', compact('layout', 'contacts', 'contact', 'messages', 'cabors', 'canBroadcast'));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $canBroadcast = $user->hasAnyRole(['admin_koni', 'staff_koni']);
        $data = $request->validate([
            'mode' => ['required', Rule::in(['users', 'cabors', 'all_cabors'])],
            'user_ids' => ['nullable', 'array'],
            'user_ids.*' => ['integer', 'distinct'],
            'cabor_ids' => ['nullable', 'array'],
            'cabor_ids.*' => ['integer', 'distinct'],
            'body' => ['nullable', 'string', 'max:3000', 'required_without:attachment'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:10240', 'required_without:body'],
        ]);

        $mode = $data['mode'];
        $userIds = $data['user_ids'] ?? [];
        $caborIds = $data['cabor_ids'] ?? [];
        if (! $canBroadcast && ($mode !== 'users' || count($userIds) !== 1)) {
            abort(403);
        }

        if ($mode === 'users') {
            $recipients = $this->eligibleUsers()->whereKeyNot($user->id)->whereKey($userIds)->get();
            if ($recipients->count() !== count($userIds) || $recipients->isEmpty()) {
                throw ValidationException::withMessages(['user_ids' => 'Pilih akun penerima aktif yang tersedia.']);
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
}
