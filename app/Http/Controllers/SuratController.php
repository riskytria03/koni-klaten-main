<?php

namespace App\Http\Controllers;

use App\Models\DocumentFolder;
use App\Models\ProfilKoni;
use App\Models\StoredDocument;
use App\Models\Surat;
use App\Models\SuratActivity;
use App\Models\SuratMessage;
use App\Models\User;
use App\Support\Letters\LetterContentSanitizer;
use App\Support\WorkflowNotifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class SuratController extends Controller
{
    public function index(Request $request): View
    {
        $prefix = $this->routePrefix($request);
        $searchInput = $request->query('q', '');
        $statusInput = $request->query('status', '');

        abort_unless(is_string($searchInput) && is_string($statusInput), 422);
        abort_unless(in_array($statusInput, array_merge([''], array_keys(Surat::statusLabels())), true), 422);

        $search = mb_substr(trim($searchInput), 0, 100);
        $status = $statusInput;
        $baseQuery = $this->queryForUser($request);
        $query = clone $baseQuery;

        if ($search !== '') {
            $query->where(function (Builder $nested) use ($search): void {
                $nested->where('perihal', 'like', "%{$search}%")
                    ->orWhere('nomor_surat', 'like', "%{$search}%")
                    ->orWhereHas('cabangOlahraga', fn (Builder $cabor) => $cabor->where('nama', 'like', "%{$search}%"));
            });
        }

        if ($status !== '') {
            $query->where('status', $status);
        }

        $items = $query
            ->with(['cabangOlahraga', 'creator', 'staff', 'decisionMaker'])
            ->latest()
            ->paginate(10)
            ->withQueryString();

        $stats = [
            'total' => (clone $baseQuery)->count(),
            'menunggu' => (clone $baseQuery)->whereIn('status', [
                Surat::STATUS_DIAJUKAN,
                Surat::STATUS_DITERUSKAN,
                Surat::STATUS_PERLU_REVISI_STAFF,
                Surat::STATUS_MENUNGGU_PENYAMPAIAN,
            ])->count(),
            'revisi' => (clone $baseQuery)->where('status', Surat::STATUS_REVISI)->count(),
            'selesai' => (clone $baseQuery)->whereIn('status', [Surat::STATUS_DITERIMA, Surat::STATUS_DITOLAK])->count(),
        ];

        return view('surat.index', $this->viewData($request) + compact('items', 'search', 'status', 'stats', 'prefix'));
    }

    public function create(Request $request): View
    {
        $prefix = $this->routePrefix($request);
        abort_unless($request->user()->hasAnyRole(['admin_koni', 'ketua_koni', 'sekretaris_koni', 'staff_koni', 'admin_cabor', 'pengurus']), 403);
        abort_unless($prefix !== 'cabor' || $request->user()->cabangOlahraga, 403, 'Akun Admin Cabor belum terhubung dengan cabang olahraga.');

        return view('surat.create', $this->viewData($request) + [
            'surat' => new Surat,
            'replyTo' => null,
            'letterhead' => $this->letterheadSnapshot(),
            'safeBodyHtml' => $this->safeEditorContent($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeLetterCreation($request);
        $validated = $request->validate($this->rules());
        $file = $request->file('file');
        $bodyHtml = ProfilKoni::current()->letter_editor_enabled
            ? app(LetterContentSanitizer::class)->sanitize($validated['body_html'] ?? '')
            : '';
        if (! $this->hasLetterContent($bodyHtml) && ! $file) {
            return back()->withErrors(['file' => 'Unggah surat atau isi surat jika editor diaktifkan.'])->withInput();
        }
        if ($this->hasLetterContent($bodyHtml) && empty($validated['penerima_nama'])) {
            return back()->withErrors(['penerima_nama' => 'Nama penerima wajib diisi untuk surat yang dibuat di editor.'])->withInput();
        }

        $path = $file?->store('surat/original', 'local');
        if ($file && ! $path) {
            throw new RuntimeException('Surat gagal disimpan ke penyimpanan.');
        }

        try {
            $surat = DB::transaction(function () use ($request, $validated, $file, $path, $bodyHtml): Surat {
                $surat = Surat::create([
                    'cabang_olahraga_id' => $request->user()->cabang_olahraga_id,
                    'created_by' => $request->user()->id,
                    'perihal' => $validated['perihal'],
                    'jenis_surat' => $validated['jenis_surat'],
                    'nomor_surat' => $validated['nomor_surat'] ?? null,
                    'tanggal_surat' => $validated['tanggal_surat'],
                    'ringkasan' => $validated['ringkasan'] ?? null,
                    'body_html' => $bodyHtml ?: null,
                    'penerima_nama' => $validated['penerima_nama'] ?? null,
                    'penerima_alamat' => $validated['penerima_alamat'] ?? null,
                    'unit_name' => $validated['unit_name'] ?? null,
                    'unit_address' => $validated['unit_address'] ?? null,
                    'kop_snapshot' => $this->letterheadSnapshot(),
                    'file_path' => $path,
                    'file_original_name' => $file?->getClientOriginalName(),
                    'status' => Surat::STATUS_DRAFT,
                ]);

                $this->recordActivity($surat, $request, 'surat_dibuat', null, Surat::STATUS_DRAFT, 'Surat dibuat sebagai draft.');

                return $surat;
            });
        } catch (Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }

        if ($request->boolean('submit')) {
            $this->submitDraftLetter($surat, $request);

            return redirect()->route($this->viewData($request)['routeBase'].'.show', $surat)
                ->with('success', 'Surat berhasil diajukan ke Staff KONI untuk diperiksa.');
        }

        return redirect()->route($this->viewData($request)['routeBase'].'.show', $surat)
            ->with('success', 'Surat berhasil disimpan sebagai draft.');
    }

    public function createReply(Request $request, Surat $surat): View
    {
        $this->authorizeLetterCreation($request);
        $surat = $this->findScopedSurat($request, $surat);
        abort_unless($surat->jenis_surat !== 'balasan', 422, 'Surat balasan tidak dapat dijadikan surat asal.');
        abort_unless($surat->status !== Surat::STATUS_DRAFT, 422, 'Surat draft belum dapat dibalas.');

        return view('surat.create', $this->viewData($request) + [
            'surat' => new Surat([
                'jenis_surat' => 'balasan',
                'perihal' => 'Balasan: '.$surat->perihal,
                'penerima_nama' => $surat->creator?->name,
            ]),
            'replyTo' => $surat,
            'letterhead' => $this->letterheadSnapshot(),
            'safeBodyHtml' => $this->safeEditorContent($request),
        ]);
    }

    public function storeReply(Request $request, Surat $surat): RedirectResponse
    {
        $this->authorizeLetterCreation($request);
        $surat = $this->findScopedSurat($request, $surat);
        abort_unless($surat->jenis_surat !== 'balasan', 422, 'Surat balasan tidak dapat dijadikan surat asal.');
        abort_unless($surat->status !== Surat::STATUS_DRAFT, 422, 'Surat draft belum dapat dibalas.');

        $request->merge(['jenis_surat' => 'balasan']);
        $validated = $request->validate($this->rules(true));
        $file = $request->file('file');
        $bodyHtml = ProfilKoni::current()->letter_editor_enabled
            ? app(LetterContentSanitizer::class)->sanitize($validated['body_html'] ?? '')
            : '';
        if (! $this->hasLetterContent($bodyHtml) && ! $file) {
            return back()->withErrors(['file' => 'Unggah surat atau isi surat jika editor diaktifkan.'])->withInput();
        }
        if ($this->hasLetterContent($bodyHtml) && empty($validated['penerima_nama'])) {
            return back()->withErrors(['penerima_nama' => 'Nama penerima wajib diisi untuk surat yang dibuat di editor.'])->withInput();
        }

        $path = $file?->store('surat/original', 'local');
        if ($file && ! $path) {
            throw new RuntimeException('Surat gagal disimpan ke penyimpanan.');
        }

        try {
            $reply = DB::transaction(function () use ($request, $validated, $file, $path, $bodyHtml, $surat): Surat {
                $reply = Surat::create([
                    'cabang_olahraga_id' => $surat->cabang_olahraga_id,
                    'created_by' => $request->user()->id,
                    'perihal' => $validated['perihal'],
                    'jenis_surat' => 'balasan',
                    'nomor_surat' => $validated['nomor_surat'] ?? null,
                    'tanggal_surat' => $validated['tanggal_surat'],
                    'ringkasan' => $validated['ringkasan'] ?? null,
                    'body_html' => $bodyHtml ?: null,
                    'penerima_nama' => $validated['penerima_nama'] ?? null,
                    'penerima_alamat' => $validated['penerima_alamat'] ?? null,
                    'unit_name' => $validated['unit_name'] ?? null,
                    'unit_address' => $validated['unit_address'] ?? null,
                    'kop_snapshot' => $this->letterheadSnapshot(),
                    'reply_to_surat_id' => $surat->id,
                    'file_path' => $path,
                    'file_original_name' => $file?->getClientOriginalName(),
                    'status' => Surat::STATUS_DRAFT,
                ]);

                $this->recordActivity($reply, $request, 'surat_balasan_dibuat', null, Surat::STATUS_DRAFT, 'Surat balasan dibuat dari surat #'.$surat->id.'.');

                return $reply;
            });
        } catch (Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }

        if ($request->boolean('submit')) {
            $this->submitDraftLetter($reply, $request);
        }

        return redirect()->route($this->viewData($request)['routeBase'].'.show', $reply)
            ->with('success', $request->boolean('submit')
                ? 'Surat balasan berhasil diajukan ke Staff KONI.'
                : 'Surat balasan berhasil disimpan sebagai draft.');
    }

    public function show(Request $request, Surat $surat): View
    {
        $surat = $this->findScopedSurat($request, $surat)
            ->load(['cabangOlahraga', 'creator', 'staff', 'decisionMaker', 'messages.sender']);
        $prefix = $this->routePrefix($request);

        SuratMessage::query()
            ->where('surat_id', $surat->id)
            ->whereNull('read_at')
            ->where(function (Builder $query) use ($request): void {
                $query->where('recipient_id', $request->user()->id)
                    ->orWhere(function (Builder $legacy) use ($request): void {
                        $legacy->whereNull('recipient_id')
                            ->where('sender_id', '!=', $request->user()->id);
                    });
            })
            ->update(['read_at' => now()]);
        $surat->load('messages.sender');

        $visibleMessages = $surat->messages->filter(function (SuratMessage $message) use ($request, $prefix): bool {
            if ($message->recipient_id === null) {
                return true;
            }

            if ($prefix === 'staff') {
                return true;
            }

            return (int) $message->recipient_id === (int) $request->user()->id
                || (int) $message->sender_id === (int) $request->user()->id;
        });
        $surat->setRelation('messages', $visibleMessages->values());
        $activities = $surat->activities()->with('actor')->get();
        $letterRecipientQuery = User::query()
            ->where('is_active', true)
            ->whereKeyNot($request->user()->id)
            ->with(['roles', 'cabangOlahraga'])
            ->orderBy('name');

        if ($prefix === 'cabor' && $request->user()->hasRole('admin_cabor')) {
            $letterRecipientQuery->whereHas('roles', fn (Builder $roles) => $roles
                ->where('name', 'staff_koni')
                ->where('guard_name', 'web'));
        } elseif ($prefix === 'cabor' && $request->user()->hasRole('pengurus')) {
            $letterRecipientQuery->whereHas('roles', fn (Builder $roles) => $roles
                ->whereIn('name', ['admin_koni', 'staff_koni', 'ketua_koni', 'sekretaris_koni', 'admin_cabor', 'pengurus'])
                ->where('guard_name', 'web'));
        } else {
            $letterRecipientQuery->whereHas('roles', fn (Builder $roles) => $roles
                ->whereIn('name', ['admin_koni', 'staff_koni', 'ketua_koni', 'sekretaris_koni', 'admin_cabor', 'pengurus'])
                ->where('guard_name', 'web'));
        }
        $letterAdminRecipients = $letterRecipientQuery->get();

        // Keputusan pimpinan KONI tidak dibuka ke Admin Cabor sebelum Staff menyampaikan hasil.
        if ($prefix === 'cabor' && $surat->status === Surat::STATUS_MENUNGGU_PENYAMPAIAN) {
            $activities = $activities->reject(fn (SuratActivity $activity) => $activity->action === 'keputusan_admin');
        }

        $safeBodyHtml = app(LetterContentSanitizer::class)->sanitize($surat->body_html ?? '');
        $relatedReplies = $surat->replies()
            ->where(function (Builder $query) use ($request): void {
                $query->where('created_by', $request->user()->id)
                    ->orWhere('status', '!=', Surat::STATUS_DRAFT);
            })
            ->latest()
            ->get();

        $folders = DocumentFolder::query()->orderBy('name')->get();

        return view('surat.show', $this->viewData($request) + compact('surat', 'activities', 'prefix', 'safeBodyHtml', 'relatedReplies', 'folders', 'letterAdminRecipients'));
    }

    public function print(Request $request, Surat $surat): View
    {
        $surat = $this->findScopedSurat($request, $surat);
        abort_unless($surat->body_html, 404, 'Surat ini tidak memiliki isi dari editor website.');

        return view('surat.cetak', [
            'surat' => $surat,
            'letterhead' => $surat->kop_snapshot ?: $this->letterheadSnapshot(),
            'safeBodyHtml' => app(LetterContentSanitizer::class)->sanitize($surat->body_html),
        ]);
    }

    public function edit(Request $request, Surat $surat): View
    {
        $surat = $this->findScopedSurat($request, $surat);
        abort_unless((int) $surat->created_by === (int) $request->user()->id, 403);
        abort_unless(in_array($surat->status, [Surat::STATUS_DRAFT, Surat::STATUS_REVISI], true), 403);

        return view('surat.edit', $this->viewData($request) + [
            'surat' => $surat,
            'replyTo' => $surat->replyTo,
            'letterhead' => $surat->kop_snapshot ?: $this->letterheadSnapshot(),
            'safeBodyHtml' => $this->safeEditorContent($request, $surat),
        ]);
    }

    public function update(Request $request, Surat $surat): RedirectResponse
    {
        $surat = $this->findScopedSurat($request, $surat);
        abort_unless((int) $surat->created_by === (int) $request->user()->id, 403);
        abort_unless(in_array($surat->status, [Surat::STATUS_DRAFT, Surat::STATUS_REVISI], true), 403);

        $validated = $request->validate($this->rules($surat->reply_to_surat_id !== null));
        $editorEnabled = ProfilKoni::current()->letter_editor_enabled;
        $bodyHtml = $editorEnabled
            ? app(LetterContentSanitizer::class)->sanitize($validated['body_html'] ?? '')
            : ($surat->body_html ?? '');
        if (! $this->hasLetterContent($bodyHtml) && ! $request->hasFile('file') && ! $surat->file_path) {
            return back()->withErrors(['file' => 'Unggah surat atau isi surat jika editor diaktifkan.'])->withInput();
        }
        if ($editorEnabled && $this->hasLetterContent($bodyHtml) && empty($validated['penerima_nama'])) {
            return back()->withErrors(['penerima_nama' => 'Nama penerima wajib diisi untuk surat yang dibuat di editor.'])->withInput();
        }
        $from = $surat->status;
        $oldPath = $surat->file_path;
        $path = $oldPath;
        $originalName = $surat->file_original_name;
        $newPath = null;

        if ($request->hasFile('file')) {
            $newFile = $request->file('file');
            $newPath = $newFile->store('surat/original', 'local');
            if (! $newPath) {
                throw new RuntimeException('Surat gagal disimpan ke penyimpanan.');
            }
            $path = $newPath;
            $originalName = $newFile->getClientOriginalName();
        }

        try {
            DB::transaction(function () use ($surat, $request, $validated, $from, $path, $originalName, $bodyHtml, $editorEnabled): void {
                $surat->update([
                    'perihal' => $validated['perihal'],
                    'jenis_surat' => $validated['jenis_surat'],
                    'nomor_surat' => $validated['nomor_surat'] ?? null,
                    'tanggal_surat' => $validated['tanggal_surat'],
                    'ringkasan' => $validated['ringkasan'] ?? null,
                    'body_html' => $bodyHtml ?: null,
                    'penerima_nama' => $editorEnabled ? ($validated['penerima_nama'] ?? null) : $surat->penerima_nama,
                    'penerima_alamat' => $editorEnabled ? ($validated['penerima_alamat'] ?? null) : $surat->penerima_alamat,
                    'unit_name' => $editorEnabled ? ($validated['unit_name'] ?? null) : $surat->unit_name,
                    'unit_address' => $editorEnabled ? ($validated['unit_address'] ?? null) : $surat->unit_address,
                    'file_path' => $path,
                    'file_original_name' => $originalName,
                    'status' => Surat::STATUS_DRAFT,
                    'catatan_staff' => null,
                ]);

                $this->recordActivity($surat, $request, 'surat_diperbarui', $from, Surat::STATUS_DRAFT, 'Admin Cabor memperbarui surat.');
            });
        } catch (Throwable $exception) {
            if ($newPath) {
                Storage::disk('local')->delete($newPath);
            }
            throw $exception;
        }

        if ($newPath && $oldPath && $oldPath !== $newPath) {
            Storage::disk('local')->delete($oldPath);
        }

        if ($request->boolean('submit')) {
            $this->submitDraftLetter($surat, $request);

            return redirect()->route($this->viewData($request)['routeBase'].'.show', $surat)->with('success', 'Surat berhasil diajukan ke Staff KONI.');
        }

        return redirect()->route($this->viewData($request)['routeBase'].'.show', $surat)->with('success', 'Surat diperbarui sebagai draft. Silakan ajukan ulang kepada Staff KONI.');
    }

    public function destroy(Request $request, Surat $surat): RedirectResponse
    {
        $surat = $this->findScopedSurat($request, $surat);
        abort_unless((int) $surat->created_by === (int) $request->user()->id, 403);
        abort_unless(in_array($surat->status, [Surat::STATUS_DRAFT, Surat::STATUS_REVISI], true), 403);

        $paths = array_filter([
            $surat->file_path,
            $surat->staff_attachment_path,
            $surat->admin_response_path,
        ]);

        DB::transaction(function () use ($surat): void {
            StoredDocument::query()->where('surat_id', $surat->id)->update([
                'surat_cabor_id' => $surat->cabang_olahraga_id,
                'surat_creator_id' => $surat->created_by,
                'surat_status' => $surat->status,
            ]);
            $surat->delete();
        });
        Storage::disk('local')->delete($paths);

        return redirect()->route($this->viewData($request)['routeBase'].'.index')->with('success', 'Surat berhasil dihapus.');
    }

    public function submit(Request $request, Surat $surat): RedirectResponse
    {
        $surat = $this->findScopedSurat($request, $surat);
        abort_unless((int) $surat->created_by === (int) $request->user()->id, 403);
        abort_unless(in_array($surat->status, [Surat::STATUS_DRAFT, Surat::STATUS_REVISI], true), 422);

        $this->submitDraftLetter($surat, $request);

        return redirect()->route($this->viewData($request)['routeBase'].'.show', $surat)
            ->with('success', 'Surat berhasil dikirim ke antrean Staff KONI.');
    }

    public function requestRevision(Request $request, Surat $surat): RedirectResponse
    {
        abort_unless($this->routePrefix($request) === 'staff', 403);
        $surat = $this->findScopedSurat($request, $surat);
        abort_unless((int) $surat->created_by !== (int) $request->user()->id, 403, 'Pembuat surat tidak dapat memeriksa suratnya sendiri.');
        abort_unless(in_array($surat->status, [Surat::STATUS_DIAJUKAN, Surat::STATUS_PERLU_REVISI_STAFF], true), 422);

        $validated = $request->validate(['catatan_staff' => ['required', 'string', 'max:3000']]);
        $from = $surat->status;
        $oldAdminResponsePath = $from === Surat::STATUS_DIAJUKAN ? $surat->admin_response_path : null;

        DB::transaction(function () use ($surat, $request, $validated, $from): void {
            $data = [
                'status' => Surat::STATUS_REVISI,
                'staff_id' => $request->user()->id,
                'catatan_staff' => $validated['catatan_staff'],
            ];

            // Jika revisi berasal dari pemeriksaan awal Staff, tidak ada keputusan Admin yang perlu dibawa.
            if ($from === Surat::STATUS_DIAJUKAN) {
                $data += [
                    'keputusan_admin' => null,
                    'catatan_admin' => null,
                    'admin_koni_id' => null,
                    'admin_response_path' => null,
                    'admin_response_original_name' => null,
                    'diputuskan_at' => null,
                ];
            }

            $surat->update($data);
            $surat->messages()->create([
                'sender_id' => $request->user()->id,
                'sender_role' => 'staff_koni',
                'message_type' => SuratMessage::TYPE_DISPOSISI,
                'body' => $validated['catatan_staff'],
            ]);
            $this->recordActivity($surat, $request, 'revisi_diminta_staff', $from, Surat::STATUS_REVISI, $validated['catatan_staff']);
        });

        if ($oldAdminResponsePath) {
            Storage::disk('local')->delete($oldAdminResponsePath);
        }

        $this->notifyLetterCreator(
            $surat,
            'Disposisi revisi dari Staff KONI',
            'Surat "'.$surat->perihal.'" perlu diperbaiki. Catatan Staff: '.$validated['catatan_staff'],
            $request->user()->id,
            'persuratan',
        );

        return redirect()->route('staff.surat.show', $surat)->with('success', 'Permintaan revisi berhasil dikirim kepada pembuat surat.');
    }

    public function forward(Request $request, Surat $surat): RedirectResponse
    {
        abort_unless($this->routePrefix($request) === 'staff', 403);
        $surat = $this->findScopedSurat($request, $surat);
        abort_unless((int) $surat->created_by !== (int) $request->user()->id, 403, 'Pembuat surat tidak dapat memeriksa suratnya sendiri.');

        // Surat yang merupakan keputusan revisi Admin harus dikembalikan ke Admin Cabor,
        // bukan boleh diteruskan kembali kepada pimpinan KONI tanpa perbaikan.
        abort_unless($surat->status === Surat::STATUS_DIAJUKAN, 422);

        $validated = $request->validate([
            'catatan_staff' => ['nullable', 'string', 'max:3000'],
            'lampiran_staff' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:10240'],
        ]);

        $oldStaffPath = $surat->staff_attachment_path;
        $oldAdminResponsePath = $surat->admin_response_path;
        $attachmentPath = null;
        $attachmentName = null;

        if ($request->hasFile('lampiran_staff')) {
            $file = $request->file('lampiran_staff');
            $attachmentPath = $file->store('surat/staff', 'local');
            $attachmentName = $file->getClientOriginalName();
        }

        try {
            DB::transaction(function () use ($surat, $request, $validated, $attachmentPath, $attachmentName): void {
                $surat->update([
                    'status' => Surat::STATUS_DITERUSKAN,
                    'staff_id' => $request->user()->id,
                    'catatan_staff' => $validated['catatan_staff'] ?? null,
                    'staff_attachment_path' => $attachmentPath,
                    'staff_attachment_original_name' => $attachmentName,
                    'diteruskan_at' => now(),
                    'keputusan_admin' => null,
                    'catatan_admin' => null,
                    'admin_response_path' => null,
                    'admin_response_original_name' => null,
                    'admin_koni_id' => null,
                    'decision_by_role' => null,
                    'diputuskan_at' => null,
                    'disampaikan_at' => null,
                ]);

                $this->recordActivity($surat, $request, 'surat_diteruskan_admin', Surat::STATUS_DIAJUKAN, Surat::STATUS_DITERUSKAN, $validated['catatan_staff'] ?? 'Surat diteruskan kepada pimpinan KONI.');
            });
        } catch (Throwable $exception) {
            if ($attachmentPath) {
                Storage::disk('local')->delete($attachmentPath);
            }
            throw $exception;
        }

        Storage::disk('local')->delete(array_filter([$oldStaffPath, $oldAdminResponsePath]));

        $notificationMessage = 'Staff KONI meneruskan surat "'.$surat->perihal.'" untuk mendapatkan keputusan pimpinan KONI.';

        WorkflowNotifier::toRole(
            'ketua_koni',
            'Surat menunggu persetujuan Ketua KONI',
            $notificationMessage,
            route('admin.persuratan.show', $surat, false),
            'persuratan',
        );
        WorkflowNotifier::toRole(
            'sekretaris_koni',
            'Surat menunggu persetujuan Sekretaris KONI',
            $notificationMessage,
            route('sekretaris.surat.show', $surat, false),
            'persuratan',
        );

        return redirect()->route('staff.surat.show', $surat)->with('success', 'Surat berhasil diteruskan kepada Ketua dan Sekretaris KONI untuk diputuskan. Admin KONI tetap dapat memantau sebagai master administrator.');
    }

    public function decide(Request $request, Surat $surat): RedirectResponse
    {
        $prefix = $this->routePrefix($request);
        abort_unless(in_array($prefix, ['admin', 'sekretaris'], true), 403);
        abort_unless($request->user()->hasAnyRole(['ketua_koni', 'sekretaris_koni']), 403, 'Hanya Ketua dan Sekretaris KONI yang dapat memberikan keputusan surat.');

        $surat = $this->findScopedSurat($request, $surat);
        abort_unless((int) $surat->created_by !== (int) $request->user()->id, 403, 'Pembuat surat tidak dapat memutuskan suratnya sendiri.');
        abort_unless($surat->status === Surat::STATUS_DITERUSKAN, 422);

        $validated = $request->validate([
            'keputusan_admin' => ['required', 'in:diterima,ditolak,revisi'],
            'catatan_admin' => ['nullable', 'string', 'max:3000', 'required_if:keputusan_admin,ditolak,revisi'],
            'file_balasan' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:10240'],
        ]);

        $oldResponsePath = $surat->admin_response_path;
        $responsePath = $oldResponsePath;
        $responseName = $surat->admin_response_original_name;
        $newResponsePath = null;

        if ($request->hasFile('file_balasan')) {
            $file = $request->file('file_balasan');
            $newResponsePath = $file->store('surat/admin', 'local');
            $responsePath = $newResponsePath;
            $responseName = $file->getClientOriginalName();
        }

        $newStatus = $validated['keputusan_admin'] === 'revisi'
            ? Surat::STATUS_PERLU_REVISI_STAFF
            : Surat::STATUS_MENUNGGU_PENYAMPAIAN;

        $decisionRole = $request->user()->hasRole('ketua_koni')
            ? 'ketua_koni'
            : 'sekretaris_koni';
        $decisionRoleLabel = match ($decisionRole) {
            'ketua_koni' => 'Ketua KONI',
            'sekretaris_koni' => 'Sekretaris KONI',
            default => 'Admin KONI',
        };

        try {
            DB::transaction(function () use ($surat, $request, $validated, $responsePath, $responseName, $newStatus, $decisionRole, $decisionRoleLabel): void {
                // Kunci baris agar keputusan Ketua dan Sekretaris tidak dapat diproses bersamaan.
                $lockedSurat = Surat::query()->lockForUpdate()->findOrFail($surat->id);
                abort_unless($lockedSurat->status === Surat::STATUS_DITERUSKAN, 422, 'Surat sudah diputuskan oleh pengguna lain.');

                $lockedSurat->update([
                    'status' => $newStatus,
                    'keputusan_admin' => $validated['keputusan_admin'],
                    'catatan_admin' => $validated['catatan_admin'] ?? null,
                    'admin_response_path' => $responsePath,
                    'admin_response_original_name' => $responseName,
                    'admin_koni_id' => $request->user()->id,
                    'decision_by_role' => $decisionRole,
                    'diputuskan_at' => now(),
                ]);

                $this->recordActivity(
                    $lockedSurat,
                    $request,
                    'keputusan_admin',
                    Surat::STATUS_DITERUSKAN,
                    $newStatus,
                    $validated['catatan_admin'] ?? ('Keputusan '.$decisionRoleLabel.': '.$validated['keputusan_admin'].'.'),
                );
            });
        } catch (Throwable $exception) {
            if ($newResponsePath) {
                Storage::disk('local')->delete($newResponsePath);
            }
            throw $exception;
        }

        if ($newResponsePath && $oldResponsePath && $oldResponsePath !== $newResponsePath) {
            Storage::disk('local')->delete($oldResponsePath);
        }

        $surat->loadMissing('staff');
        $decisionLabel = match ($validated['keputusan_admin']) {
            'diterima' => 'disetujui',
            'ditolak' => 'ditolak',
            default => 'memerlukan revisi',
        };
        WorkflowNotifier::toUser(
            $surat->staff,
            'Keputusan surat tersedia',
            $decisionRoleLabel.' telah memutuskan surat "'.$surat->perihal.'": '.$decisionLabel.'. Silakan tindak lanjuti dan sampaikan hasilnya.',
            route('staff.surat.show', $surat, false),
            'persuratan',
        );

        $otherApproverRole = match ($decisionRole) {
            'ketua_koni' => 'sekretaris_koni',
            'sekretaris_koni' => 'ketua_koni',
            default => null,
        };
        if ($otherApproverRole) {
            $otherApproverUrl = $otherApproverRole === 'ketua_koni'
                ? route('admin.persuratan.show', $surat, false)
                : route('sekretaris.surat.show', $surat, false);

            WorkflowNotifier::toRole(
                $otherApproverRole,
                'Surat telah diputuskan',
                $decisionRoleLabel.' telah memberikan keputusan atas surat "'.$surat->perihal.'". Tidak diperlukan persetujuan kedua.',
                $otherApproverUrl,
                'persuratan',
            );
        }

        $message = $validated['keputusan_admin'] === 'revisi'
            ? 'Keputusan revisi disimpan. Staff KONI perlu meneruskan catatan kepada pembuat surat.'
            : 'Keputusan '.$decisionRoleLabel.' tersimpan. Staff KONI perlu menyampaikan hasil kepada pembuat surat.';
        $detailRoute = $prefix === 'sekretaris' ? 'sekretaris.surat.show' : 'admin.persuratan.show';

        return redirect()->route($detailRoute, $surat)->with('success', $message);
    }

    public function deliver(Request $request, Surat $surat): RedirectResponse
    {
        abort_unless($this->routePrefix($request) === 'staff', 403);
        $surat = $this->findScopedSurat($request, $surat);
        abort_unless((int) $surat->created_by !== (int) $request->user()->id, 403, 'Pembuat surat tidak dapat menyampaikan keputusan atas suratnya sendiri.');
        abort_unless(
            $surat->status === Surat::STATUS_MENUNGGU_PENYAMPAIAN
                && in_array($surat->keputusan_admin, ['diterima', 'ditolak'], true),
            422
        );

        $validated = $request->validate([
            'catatan_disposisi' => ['nullable', 'string', 'max:3000'],
            'lampiran_disposisi' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:10240'],
            'recipient_ids' => ['nullable', 'array'],
            'recipient_ids.*' => ['integer', 'distinct'],
        ]);

        $recipientIds = array_values(array_unique($validated['recipient_ids'] ?? []));
        $recipients = collect();
        if ($recipientIds !== []) {
            $recipients = User::query()
                ->where('is_active', true)
                ->whereKey($recipientIds)
                ->whereKeyNot($request->user()->id)
                ->whereHas('roles', fn (Builder $roles) => $roles
                    ->whereIn('name', ['admin_koni', 'staff_koni', 'ketua_koni', 'sekretaris_koni', 'admin_cabor', 'pengurus'])
                    ->where('guard_name', 'web'))
                ->get();
            if ($recipients->count() !== count($recipientIds)) {
                throw ValidationException::withMessages([
                    'recipient_ids' => 'Pilih penerima admin aktif yang tersedia.',
                ]);
            }
        }

        $attachmentPath = null;
        $attachmentName = null;

        if ($request->hasFile('lampiran_disposisi')) {
            $file = $request->file('lampiran_disposisi');
            $attachmentPath = $file->store('surat/disposisi', 'local');
            $attachmentName = $file->getClientOriginalName();
        }

        $from = $surat->status;
        $finalStatus = $surat->keputusan_admin === 'diterima'
            ? Surat::STATUS_DITERIMA
            : Surat::STATUS_DITOLAK;
        $defaultMessage = 'Staff KONI menyampaikan hasil keputusan pimpinan KONI: '
            .($finalStatus === Surat::STATUS_DITERIMA ? 'surat diterima.' : 'surat ditolak.');
        $dispositionBody = trim((string) ($validated['catatan_disposisi'] ?? '')) ?: $defaultMessage;

        try {
            DB::transaction(function () use ($surat, $request, $from, $finalStatus, $dispositionBody, $attachmentPath, $attachmentName, $recipients): void {
                $surat->update([
                    'status' => $finalStatus,
                    'staff_id' => $request->user()->id,
                    'disampaikan_at' => now(),
                ]);

                if ($recipients->isEmpty()) {
                    $surat->messages()->create([
                        'sender_id' => $request->user()->id,
                        'recipient_id' => null,
                        'sender_role' => 'staff_koni',
                        'message_type' => SuratMessage::TYPE_DISPOSISI,
                        'body' => $dispositionBody,
                        'attachment_path' => $attachmentPath,
                        'attachment_original_name' => $attachmentName,
                    ]);
                } else {
                    foreach ($recipients as $recipient) {
                        $surat->messages()->create([
                            'sender_id' => $request->user()->id,
                            'recipient_id' => $recipient->id,
                            'sender_role' => 'staff_koni',
                            'message_type' => SuratMessage::TYPE_DISPOSISI,
                            'body' => $dispositionBody,
                            'attachment_path' => $attachmentPath,
                            'attachment_original_name' => $attachmentName,
                        ]);
                    }
                }

                $this->recordActivity($surat, $request, 'hasil_disampaikan', $from, $finalStatus, $dispositionBody);
            });
        } catch (Throwable $exception) {
            if ($attachmentPath) {
                Storage::disk('local')->delete($attachmentPath);
            }

            throw $exception;
        }

        if ($recipients->isEmpty()) {
            $this->notifyLetterCreator(
                $surat,
                'Disposisi surat dari Staff KONI',
                'Hasil keputusan untuk surat "'.$surat->perihal.'" sudah disampaikan. Buka detail surat untuk membaca disposisi dan memberikan balasan.',
                $request->user()->id,
                'persuratan',
            );
            $success = 'Hasil keputusan dan disposisi berhasil disampaikan kepada pembuat surat.';
        } else {
            foreach ($recipients as $recipient) {
                $detailRoute = $recipient->hasRole('admin_cabor') || $recipient->hasRole('pengurus')
                    ? 'cabor.surat.show'
                    : ($recipient->hasRole('sekretaris_koni') ? 'sekretaris.surat.show' : 'admin.persuratan.show');

                WorkflowNotifier::toUser(
                    $recipient,
                    'Disposisi surat dari Staff KONI',
                    'Hasil keputusan untuk surat "'.$surat->perihal.'" sudah disampaikan.',
                    route($detailRoute, $surat, false),
                    'persuratan',
                    $request->user()->id,
                );
            }
            $success = 'Hasil keputusan dan disposisi berhasil disampaikan kepada '.$recipients->count().' admin penerima.';
        }

        return redirect()->route('staff.surat.show', $surat)->with('success', $success);
    }

    public function sendDisposition(Request $request, Surat $surat): RedirectResponse
    {
        abort_unless($this->routePrefix($request) === 'staff', 403);
        $surat = $this->findScopedSurat($request, $surat);
        abort_unless(in_array($surat->status, [
            Surat::STATUS_REVISI,
            Surat::STATUS_DITERIMA,
            Surat::STATUS_DITOLAK,
        ], true), 422);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:3000'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:10240'],
            'recipient_ids' => ['nullable', 'array'],
            'recipient_ids.*' => ['integer', 'distinct'],
        ]);

        $validated['body'] = trim($validated['body']);
        if ($validated['body'] === '') {
            return back()->withErrors(['body' => 'Isi pesan disposisi wajib diisi.'])->withInput();
        }

        $recipientIds = array_values(array_unique($validated['recipient_ids'] ?? []));
        $recipients = collect();
        if ($recipientIds !== []) {
            $recipients = User::query()
                ->where('is_active', true)
                ->whereKey($recipientIds)
                ->whereKeyNot($request->user()->id)
                ->whereHas('roles', fn (Builder $roles) => $roles
                    ->whereIn('name', ['admin_koni', 'staff_koni', 'ketua_koni', 'sekretaris_koni', 'admin_cabor', 'pengurus'])
                    ->where('guard_name', 'web'))
                ->get();
            if ($recipients->count() !== count($recipientIds)) {
                throw ValidationException::withMessages([
                    'recipient_ids' => 'Pilih penerima admin aktif yang tersedia.',
                ]);
            }
        }

        $path = null;
        $originalName = null;
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $path = $file->store('surat/pesan', 'local');
            $originalName = $file->getClientOriginalName();
        }

        try {
            DB::transaction(function () use ($surat, $request, $validated, $path, $originalName, $recipients): void {
                if ($recipients->isEmpty()) {
                    $surat->messages()->create([
                        'sender_id' => $request->user()->id,
                        'recipient_id' => null,
                        'sender_role' => 'staff_koni',
                        'message_type' => SuratMessage::TYPE_DISPOSISI,
                        'body' => $validated['body'],
                        'attachment_path' => $path,
                        'attachment_original_name' => $originalName,
                    ]);
                } else {
                    foreach ($recipients as $recipient) {
                        $surat->messages()->create([
                            'sender_id' => $request->user()->id,
                            'recipient_id' => $recipient->id,
                            'sender_role' => 'staff_koni',
                            'message_type' => SuratMessage::TYPE_DISPOSISI,
                            'body' => $validated['body'],
                            'attachment_path' => $path,
                            'attachment_original_name' => $originalName,
                        ]);
                    }
                }

                $this->recordActivity($surat, $request, 'disposisi_dikirim_ke_cabor', $surat->status, $surat->status, $validated['body']);
            });
        } catch (Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }

            throw $exception;
        }

        if ($recipients->isEmpty()) {
            $this->notifyLetterCreator(
                $surat,
                'Pesan baru dari Staff KONI',
                'Staff KONI mengirim pesan untuk surat "'.$surat->perihal.'".',
                $request->user()->id,
                'persuratan',
            );
        } else {
            foreach ($recipients as $recipient) {
                $detailRoute = $recipient->hasRole('admin_cabor') || $recipient->hasRole('pengurus')
                    ? 'cabor.surat.show'
                    : ($recipient->hasRole('sekretaris_koni') ? 'sekretaris.surat.show' : 'admin.persuratan.show');

                WorkflowNotifier::toUser(
                    $recipient,
                    'Pesan baru dari Staff KONI',
                    'Staff KONI mengirim pesan untuk surat "'.$surat->perihal.'".',
                    route($detailRoute, $surat, false),
                    'persuratan',
                    $request->user()->id,
                );
            }
        }

        $success = $recipients->isEmpty()
            ? 'Pesan disposisi berhasil dikirim kepada pembuat surat.'
            : 'Pesan disposisi berhasil dikirim kepada '.$recipients->count().' admin penerima.';

        return redirect()->route('staff.surat.show', $surat)->with('success', $success);
    }

    public function reply(Request $request, Surat $surat): RedirectResponse
    {
        $prefix = $this->routePrefix($request);
        $user = $request->user();
        $isCabor = $prefix === 'cabor' && $user->isCaborManager();
        $isKetua = $prefix === 'admin' && $user->hasRole('ketua_koni');
        $isSekretaris = $prefix === 'sekretaris' && $user->hasRole('sekretaris_koni');
        $isAdminMaster = $prefix === 'admin' && $user->hasRole('admin_koni');
        $isStaff = $prefix === 'staff' && $user->hasRole('staff_koni');

        abort_unless($isCabor || $isKetua || $isSekretaris || $isAdminMaster || $isStaff, 403);

        $surat = $this->findScopedSurat($request, $surat);
        if ($isCabor) {
            abort_unless(in_array($surat->status, [
                Surat::STATUS_REVISI,
                Surat::STATUS_DITERIMA,
                Surat::STATUS_DITOLAK,
            ], true), 422);
        }

        $validated = $request->validate([
            'body' => ['nullable', 'string', 'max:3000', 'required_without:attachment'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:10240', 'required_without:body'],
            'recipient_ids' => ['nullable', 'array'],
            'recipient_ids.*' => ['integer', 'distinct'],
        ]);

        $senderRole = $isCabor
            ? ($user->hasRole('pengurus') ? 'pengurus' : 'admin_cabor')
            : ($isKetua ? 'ketua_koni' : ($isSekretaris ? 'sekretaris_koni' : ($isAdminMaster ? 'admin_koni' : 'staff_koni')));
        $senderLabel = match ($senderRole) {
            'admin_cabor' => 'Admin Cabor',
            'pengurus' => 'Pengurus KONI',
            'ketua_koni' => 'Ketua KONI',
            'sekretaris_koni' => 'Sekretaris KONI',
            'admin_koni' => 'Admin Master',
            'staff_koni' => 'Staff KONI',
        };

        $recipientIds = array_values(array_unique($validated['recipient_ids'] ?? []));
        $recipients = collect();
        if ($recipientIds !== []) {
            $recipientQuery = User::query()
                ->where('is_active', true)
                ->whereKey($recipientIds)
                ->whereKeyNot($user->id);

            if ($isCabor && $user->hasRole('admin_cabor')) {
                $recipientQuery->whereHas('roles', fn (Builder $roles) => $roles
                    ->where('name', 'staff_koni')
                    ->where('guard_name', 'web'));
            } elseif (! $isCabor) {
                $recipientQuery->whereHas('roles', fn (Builder $roles) => $roles
                    ->whereIn('name', ['admin_koni', 'staff_koni', 'ketua_koni', 'sekretaris_koni', 'admin_cabor', 'pengurus'])
                    ->where('guard_name', 'web'));
            } else {
                $recipientQuery->whereHas('roles', fn (Builder $roles) => $roles
                    ->whereIn('name', ['admin_koni', 'staff_koni', 'ketua_koni', 'sekretaris_koni', 'admin_cabor', 'pengurus'])
                    ->where('guard_name', 'web'));
            }

            $recipients = $recipientQuery->get();
            if ($recipients->count() !== count($recipientIds)) {
                throw ValidationException::withMessages([
                    'recipient_ids' => 'Pilih penerima aktif yang tersedia.',
                ]);
            }
        } elseif ($isCabor) {
            $recipients = $user->hasRole('admin_cabor')
                ? User::whereHas('roles', fn (Builder $roles) => $roles
                    ->where('name', 'staff_koni')
                    ->where('guard_name', 'web'))
                    ->where('is_active', true)
                    ->get()
                : collect();
        }
        $path = null;
        $originalName = null;
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $path = $file->store('surat/balasan-'.$senderRole, 'local');
            $originalName = $file->getClientOriginalName();
        }

        $body = trim((string) ($validated['body'] ?? ''));
        if ($body === '' && ! $request->hasFile('attachment')) {
            return back()->withErrors(['body' => 'Isi komentar atau unggah dokumen balasan.'])->withInput();
        }

        try {
            DB::transaction(function () use ($surat, $request, $body, $path, $originalName, $senderRole, $senderLabel, $recipients): void {
                if ($recipients->isEmpty()) {
                    $surat->messages()->create([
                        'sender_id' => $request->user()->id,
                        'recipient_id' => null,
                        'sender_role' => $senderRole,
                        'message_type' => SuratMessage::TYPE_BALASAN,
                        'body' => $body !== '' ? $body : null,
                        'attachment_path' => $path,
                        'attachment_original_name' => $originalName,
                    ]);
                } else {
                    foreach ($recipients as $recipient) {
                        $surat->messages()->create([
                            'sender_id' => $request->user()->id,
                            'recipient_id' => $recipient->id,
                            'sender_role' => $senderRole,
                            'message_type' => SuratMessage::TYPE_BALASAN,
                            'body' => $body !== '' ? $body : null,
                            'attachment_path' => $path,
                            'attachment_original_name' => $originalName,
                        ]);
                    }
                }

                $this->recordActivity(
                    $surat,
                    $request,
                    'balasan_'.$senderRole.'_dikirim',
                    $surat->status,
                    $surat->status,
                    $body !== '' ? $body : $senderLabel.' mengunggah dokumen balasan.'
                );
            });
        } catch (Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }

            throw $exception;
        }

        $notificationTitle = 'Balasan baru dari '.$senderLabel;
        $notificationBody = $senderLabel.' mengirim komentar atau dokumen balasan untuk surat "'.$surat->perihal.'".';
        $staffNotificationUrl = route('staff.surat.show', $surat, false);
        $caborNotificationUrl = route('cabor.surat.show', $surat, false);

        if ($recipients->isNotEmpty()) {
            foreach ($recipients as $recipient) {
                $detailRoute = $recipient->hasRole('staff_koni')
                    ? $staffNotificationUrl
                    : ($recipient->hasRole('admin_cabor') || $recipient->hasRole('pengurus')
                        ? $caborNotificationUrl
                        : ($recipient->hasRole('sekretaris_koni')
                            ? route('sekretaris.surat.show', $surat, false)
                            : route('admin.persuratan.show', $surat, false)));
                WorkflowNotifier::toUser($recipient, $notificationTitle, $notificationBody, $detailRoute, 'persuratan', $user->id);
            }
        } elseif ($isCabor) {
            if ($surat->staff) {
                WorkflowNotifier::toUser($surat->staff, $notificationTitle, $notificationBody, $staffNotificationUrl, 'persuratan', $user->id);
            } else {
                WorkflowNotifier::toRole('staff_koni', $notificationTitle, $notificationBody, $staffNotificationUrl, 'persuratan', null, $user->id);
            }
        } else {
            WorkflowNotifier::toUser($surat->staff, $notificationTitle, $notificationBody, $staffNotificationUrl, 'persuratan', $user->id);
            WorkflowNotifier::toCaborAdmins($surat->cabang_olahraga_id, $notificationTitle, $notificationBody, $caborNotificationUrl, 'persuratan');
        }

        $redirectRoute = match ($prefix) {
            'admin' => 'admin.persuratan.show',
            'sekretaris' => 'sekretaris.surat.show',
            default => 'cabor.surat.show',
        };

        return redirect()->route($redirectRoute, $surat)->with('success', 'Balasan berhasil dikirim.');
    }

    public function downloadMessageAttachment(
        Request $request,
        Surat $surat,
        SuratMessage $message,
    ): StreamedResponse {
        $surat = $this->findScopedSurat($request, $surat);
        abort_unless((int) $message->surat_id === (int) $surat->id, 404);
        abort_unless(
            $message->recipient_id === null
                || (int) $message->recipient_id === (int) $request->user()->id
                || (int) $message->sender_id === (int) $request->user()->id,
            404,
        );
        abort_unless($message->attachment_path && Storage::disk('local')->exists($message->attachment_path), 404);

        return Storage::disk('local')->download(
            $message->attachment_path,
            $message->attachment_original_name ?: basename($message->attachment_path),
        );
    }

    public function updateMessage(Request $request, SuratMessage $message): RedirectResponse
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

        return redirect()->to($this->suratMessageRedirectUrl($request, $message))
            ->with('success', 'Pesan persuratan berhasil diedit.');
    }

    public function destroyMessage(Request $request, SuratMessage $message): RedirectResponse
    {
        abort_unless((int) $message->sender_id === (int) $request->user()->id, 403);
        $message->delete();

        return redirect()->to($this->suratMessageRedirectUrl($request, $message))
            ->with('success', 'Pesan persuratan berhasil dihapus.');
    }

    private function suratMessageRedirectUrl(Request $request, SuratMessage $message): string
    {
        $user = $request->user();
        $surat = $message->surat;

        if ($user->hasRole('staff_koni')) {
            return route('staff.surat.show', $surat);
        }
        if ($user->hasRole('sekretaris_koni')) {
            return route('sekretaris.surat.show', $surat);
        }
        if ($user->hasRole('admin_koni') || $user->hasRole('ketua_koni')) {
            return route('admin.persuratan.show', $surat);
        }

        return route('cabor.surat.show', $surat);
    }

    public function download(Request $request, Surat $surat, string $jenis): StreamedResponse
    {
        $surat = $this->findScopedSurat($request, $surat);
        $prefix = $this->routePrefix($request);
        $file = match ($jenis) {
            'asli' => [$surat->file_path, $surat->file_original_name],
            'staff' => [$surat->staff_attachment_path, $surat->staff_attachment_original_name],
            'balasan' => [$surat->admin_response_path, $surat->admin_response_original_name],
            default => abort(404),
        };

        if ($prefix === 'cabor' && $jenis === 'staff') {
            abort_unless(in_array($surat->status, [Surat::STATUS_REVISI, Surat::STATUS_DITERIMA, Surat::STATUS_DITOLAK], true), 404);
        }

        if ($prefix === 'cabor' && $jenis === 'balasan') {
            abort_unless(in_array($surat->status, [Surat::STATUS_REVISI, Surat::STATUS_DITERIMA, Surat::STATUS_DITOLAK], true), 404);
        }

        abort_unless($file[0] && Storage::disk('local')->exists($file[0]), 404);

        return Storage::disk('local')->download($file[0], $file[1] ?: basename($file[0]));
    }

    private function rules(bool $allowBalasan = false): array
    {
        $jenisSurat = array_keys(Surat::jenisSuratLabels());
        if (! $allowBalasan) {
            $jenisSurat = array_diff($jenisSurat, ['balasan']);
        }

        return [
            'perihal' => ['required', 'string', 'max:200'],
            'jenis_surat' => ['required', 'in:'.implode(',', $jenisSurat)],
            'nomor_surat' => ['nullable', 'string', 'max:100'],
            'tanggal_surat' => ['required', 'date'],
            'ringkasan' => ['nullable', 'string', 'max:5000'],
            'body_html' => ['nullable', 'string', 'max:60000'],
            'penerima_nama' => ['nullable', 'string', 'max:180'],
            'penerima_alamat' => ['nullable', 'string', 'max:3000'],
            'unit_name' => ['nullable', 'string', 'max:180'],
            'unit_address' => ['nullable', 'string', 'max:1000'],
            'file' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:10240'],
        ];
    }

    private function queryForUser(Request $request): Builder
    {
        $prefix = $this->routePrefix($request);

        return Surat::query()
            ->visibleFor($request->user(), $prefix)
            ->with(['cabangOlahraga', 'creator', 'staff', 'decisionMaker']);
    }

    private function findScopedSurat(Request $request, Surat $surat): Surat
    {
        return $this->queryForUser($request)->whereKey($surat->getKey())->firstOrFail();
    }

    private function viewData(Request $request): array
    {
        $prefix = $this->routePrefix($request);

        return [
            'layout' => match ($prefix) {
                'admin' => 'layouts.admin',
                'sekretaris' => 'layouts.sekretaris',
                'staff' => 'layouts.staff',
                'cabor' => 'layouts.cabor',
            },
            'routePrefix' => $prefix,
            'routeBase' => $prefix === 'admin' ? 'admin.persuratan' : $prefix.'.surat',
            'cabor' => $prefix === 'cabor' ? $request->user()->cabangOlahraga : null,
            'letterEditorEnabled' => ProfilKoni::current()->letter_editor_enabled,
        ];
    }

    private function authorizeLetterCreation(Request $request): void
    {
        $prefix = $this->routePrefix($request);
        abort_unless($request->user()->hasAnyRole(['admin_koni', 'ketua_koni', 'sekretaris_koni', 'staff_koni', 'admin_cabor', 'pengurus']), 403);
        abort_unless($prefix !== 'cabor' || $request->user()->cabangOlahraga, 403, 'Akun Admin Cabor belum terhubung dengan cabang olahraga.');
    }

    /**
     * @return array{nama_organisasi: string, nama_singkat: string, alamat: ?string, logo_path: ?string}
     */
    private function letterheadSnapshot(): array
    {
        $profil = ProfilKoni::current();

        return [
            'nama_organisasi' => $profil->nama_organisasi,
            'nama_singkat' => $profil->nama_singkat,
            'alamat' => $profil->alamat,
            'logo_path' => $profil->logo_path,
        ];
    }

    private function safeEditorContent(Request $request, ?Surat $surat = null): string
    {
        $content = $request->old('body_html', $surat?->body_html ?? '');

        return app(LetterContentSanitizer::class)->sanitize(is_string($content) ? $content : '');
    }

    private function hasLetterContent(string $html): bool
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(str_replace("\u{00A0}", ' ', $text)) !== '';
    }

    private function notifyLetterCreator(
        Surat $surat,
        string $title,
        string $message,
        int $exceptUserId,
        string $category,
    ): void {
        $surat->loadMissing('creator');
        $creator = $surat->creator;

        if ($creator?->isCaborManager() && $surat->cabang_olahraga_id) {
            WorkflowNotifier::toCaborAdmins(
                (int) $surat->cabang_olahraga_id,
                $title,
                $message,
                route('cabor.surat.show', $surat, false),
                $category,
                $exceptUserId,
            );

            return;
        }

        if (! $creator) {
            return;
        }

        $detailRoute = match (true) {
            $creator->hasAnyRole(['admin_koni', 'ketua_koni']) => 'admin.persuratan.show',
            $creator->hasRole('sekretaris_koni') => 'sekretaris.surat.show',
            $creator->hasRole('staff_koni') => 'staff.surat.show',
            default => 'cabor.surat.show',
        };

        WorkflowNotifier::toUser(
            $creator,
            $title,
            $message,
            route($detailRoute, $surat, false),
            $category,
            $exceptUserId,
        );
    }

    private function submitDraftLetter(Surat $surat, Request $request): void
    {
        $from = $surat->status;
        DB::transaction(function () use ($surat, $request, $from): void {
            $surat->update([
                'status' => Surat::STATUS_DIAJUKAN,
                'diajukan_at' => now(),
                'catatan_staff' => null,
            ]);
            $this->recordActivity($surat, $request, 'surat_diajukan', $from, Surat::STATUS_DIAJUKAN, 'Surat diajukan kepada Staff KONI.');
        });

        $surat->loadMissing('cabangOlahraga');
        WorkflowNotifier::toRole(
            'staff_koni',
            'Surat baru menunggu pemeriksaan',
            ($surat->cabangOlahraga?->nama ? 'Cabang '.$surat->cabangOlahraga->nama : 'Pengguna KONI')
                .' mengajukan surat "'.$surat->perihal.'".',
            route('staff.surat.show', $surat, false),
            'persuratan',
            null,
            $request->user()->id,
        );
    }

    private function routePrefix(Request $request): string
    {
        $name = $request->route()?->getName() ?? '';

        if (str_starts_with($name, 'admin.persuratan.') || str_starts_with($name, 'admin.surat.')) {
            return 'admin';
        }

        foreach (['staff', 'sekretaris', 'cabor'] as $prefix) {
            if (str_starts_with($name, $prefix.'.surat.')) {
                return $prefix;
            }
        }

        abort(403);
    }

    private function recordActivity(
        Surat $surat,
        Request $request,
        string $action,
        ?string $from,
        ?string $to,
        ?string $note = null,
    ): void {
        $surat->activities()->create([
            'actor_id' => $request->user()->id,
            'action' => $action,
            'status_from' => $from,
            'status_to' => $to,
            'catatan' => $note,
        ]);
    }
}
