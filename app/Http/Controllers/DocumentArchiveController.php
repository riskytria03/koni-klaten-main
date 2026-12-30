<?php

namespace App\Http\Controllers;

use App\Models\DocumentFolder;
use App\Models\StoredDocument;
use App\Models\Surat;
use App\Models\SuratMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class DocumentArchiveController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'folder_id' => ['nullable', 'string'],
        ]);

        $search = trim($validated['q'] ?? '');
        $folderId = $request->input('folder_id');
        $letterPrefix = $this->letterPrefix($request->user());
        $documentsQuery = StoredDocument::query()->visibleFor($request->user(), $letterPrefix)->with(['folder', 'uploader']);

        if ($search !== '') {
            $documentsQuery->where(function (Builder $query) use ($search): void {
                $query->where('original_name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('folder', function (Builder $folderQuery) use ($search): void {
                        $folderQuery->where('name', 'like', "%{$search}%");
                    });
            });
        }

        if ($folderId !== null) {
            $documentsQuery->where('folder_id', $folderId);
        }

        $documents = $documentsQuery
            ->latest()
            ->paginate(12)
            ->withQueryString();

        $letterRouteBase = $letterPrefix === 'admin' ? 'admin.persuratan' : $letterPrefix.'.surat';
        $letters = Surat::query()
            ->visibleFor($request->user(), $letterPrefix)
            ->where('in_document_archive', true)
            ->with('cabangOlahraga')
            ->orderBy('cabang_olahraga_id')
            ->orderBy('jenis_surat')
            ->latest()
            ->paginate(20, ['*'], 'surat_page')
            ->withQueryString();

        return view('arsip-dokumen.index', [
            'layout' => $this->layoutFor($request->user()),
            'documents' => $documents,
            'folders' => DocumentFolder::query()->withCount(['documents' => fn (Builder $query) => $query->visibleFor($request->user(), $letterPrefix)])->orderBy('name')->get(),
            'search' => $search,
            'selectedFolderId' => $folderId === null ? null : (int) $folderId,
            'letters' => $letters,
            'letterRouteBase' => $letterRouteBase,
            'stats' => [
                'folders' => DocumentFolder::query()->count(),
                'documents' => StoredDocument::query()->visibleFor($request->user(), $letterPrefix)->count(),
                'size' => StoredDocument::query()->visibleFor($request->user(), $letterPrefix)->sum('file_size'),
            ],
        ]);
    }

    public function storeFolder(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120', 'unique:document_folders,name'],
        ]);

        DocumentFolder::query()->create([
            'name' => trim($validated['name']),
            'created_by' => $request->user()->id,
        ]);

        return redirect()->route('arsip-dokumen.index')->with('success', 'Folder berhasil dibuat.');
    }

    public function updateFolder(Request $request, DocumentFolder $documentFolder): RedirectResponse
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('document_folders', 'name')->ignore($documentFolder->id),
            ],
        ]);

        $documentFolder->update(['name' => trim($validated['name'])]);

        return redirect()
            ->route('arsip-dokumen.index', ['folder_id' => $documentFolder->id])
            ->with('success', 'Nama folder berhasil diperbarui.');
    }

    public function destroyFolder(DocumentFolder $documentFolder): RedirectResponse
    {
        if ($documentFolder->documents()->exists()) {
            return redirect()
                ->route('arsip-dokumen.index', ['folder_id' => $documentFolder->id])
                ->with('error', 'Folder tidak dapat dihapus selama masih berisi dokumen.');
        }

        $documentFolder->delete();

        return redirect()->route('arsip-dokumen.index')->with('success', 'Folder berhasil dihapus.');
    }

    public function storeDocument(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'new_folder_name' => [
                'nullable',
                'string',
                'max:120',
                Rule::unique('document_folders', 'name'),
            ],
            'description' => ['nullable', 'string', 'max:1000'],
            'file' => [
                'required',
                'file',
                'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png',
                'max:10240',
            ],
        ]);

        $folderId = $request->input('folder_id');
        $newFolderName = trim($validated['new_folder_name'] ?? '');

        if ($request->input('folder_id') === '__new') {
            $folderId = null;
        } elseif ($folderId !== null && $folderId !== '') {
            $folderId = (int) $folderId;

            if (! DocumentFolder::query()->whereKey($folderId)->exists()) {
                return redirect()
                    ->back()
                    ->withInput()
                    ->withErrors(['folder_id' => 'Folder yang dipilih tidak tersedia.']);
            }
        }

        if ($newFolderName !== '' && $folderId === null) {
            $folder = DocumentFolder::query()->create([
                'name' => $newFolderName,
                'created_by' => $request->user()->id,
            ]);
            $folderId = $folder->id;
        }

        if ($folderId === null) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['folder_id' => 'Pilih folder atau buat folder baru sebelum menyimpan dokumen.']);
        }

        $file = $validated['file'];
        $path = $file->store('arsip-dokumen', 'local');

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('Dokumen gagal disimpan ke penyimpanan.');
        }

        try {
            $document = DB::transaction(fn (): StoredDocument => StoredDocument::query()->create([
                'folder_id' => (int) $folderId,
                'uploaded_by' => $request->user()->id,
                'original_name' => $file->getClientOriginalName(),
                'description' => $validated['description'] ?? null,
                'file_path' => $path,
                'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
                'file_size' => (int) $file->getSize(),
            ]));
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return redirect()
            ->route('arsip-dokumen.index', ['folder_id' => $document->folder_id])
            ->with('success', 'Dokumen berhasil disimpan.');
    }

    public function preview(Request $request, StoredDocument $storedDocument): StreamedResponse
    {
        $storedDocument = $this->visibleDocument($request, $storedDocument);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($storedDocument->file_path), 404);

        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($disk->path($storedDocument->file_path));
        abort_unless(in_array($mimeType, StoredDocument::PREVIEWABLE_MIME_TYPES, true), 415);

        return $disk->response($storedDocument->file_path, $storedDocument->original_name, [
            'Content-Type' => $mimeType,
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
        ]);
    }

    public function download(Request $request, StoredDocument $storedDocument): StreamedResponse
    {
        $storedDocument = $this->visibleDocument($request, $storedDocument);
        abort_unless(Storage::disk('local')->exists($storedDocument->file_path), 404);

        return Storage::disk('local')->download(
            $storedDocument->file_path,
            $storedDocument->original_name,
        );
    }

    public function destroyDocument(Request $request, StoredDocument $storedDocument): RedirectResponse
    {
        $storedDocument = $this->visibleDocument($request, $storedDocument);
        $disk = Storage::disk('local');

        if ($disk->exists($storedDocument->file_path) && ! $disk->delete($storedDocument->file_path)) {
            throw new RuntimeException('Dokumen gagal dihapus dari penyimpanan.');
        }

        DB::transaction(fn (): bool => $storedDocument->delete());

        return redirect()
            ->route('arsip-dokumen.index', ['folder_id' => $storedDocument->folder_id])
            ->with('success', 'Dokumen berhasil dihapus.');
    }

    public function previewLetterFile(Request $request, Surat $surat, string $jenis): StreamedResponse
    {
        [$path, $name] = $this->letterFile($request, $surat, $jenis);
        $disk = Storage::disk('local');
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($disk->path($path));
        abort_unless(in_array($mime, StoredDocument::PREVIEWABLE_MIME_TYPES, true), 415);

        return $disk->response($path, $name, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
        ]);
    }

    public function saveLetterFile(Request $request, Surat $surat, string $jenis): RedirectResponse
    {
        $validated = $request->validate(['folder_id' => ['required', 'integer', 'exists:document_folders,id']]);
        [$path, $name, $surat] = $this->letterFile($request, $surat, $jenis);
        $disk = Storage::disk('local');
        $copy = 'arsip-dokumen/'.Str::uuid()->toString();
        if (! $disk->copy($path, $copy)) {
            throw new RuntimeException('Salinan surat gagal disimpan ke arsip.');
        }

        try {
            StoredDocument::query()->create([
                'folder_id' => $validated['folder_id'],
                'uploaded_by' => $request->user()->id,
                'original_name' => $name,
                'description' => $surat->perihal,
                'file_path' => $copy,
                'mime_type' => $disk->mimeType($copy) ?: 'application/octet-stream',
                'file_size' => $disk->size($copy),
                'is_surat_archive' => true,
                'surat_id' => $surat->id,
                'surat_cabor_id' => $surat->cabang_olahraga_id,
                'surat_creator_id' => $surat->created_by,
                'surat_status' => $surat->status,
                'surat_file_type' => $jenis,
            ]);
        } catch (Throwable $exception) {
            $disk->delete($copy);
            throw $exception;
        }

        return back()->with('success', 'Salinan file berhasil disimpan ke folder arsip.');
    }

    private function letterFile(Request $request, Surat $surat, string $jenis): array
    {
        $prefix = $this->letterPrefix($request->user());
        $surat = Surat::query()->visibleFor($request->user(), $prefix)->whereKey($surat->id)->firstOrFail();
        if ($prefix === 'cabor' && in_array($jenis, ['staff', 'balasan'], true)) {
            abort_unless(in_array($surat->status, [Surat::STATUS_REVISI, Surat::STATUS_DITERIMA, Surat::STATUS_DITOLAK], true), 404);
        }
        if ($jenis === 'pesan') {
            $message = SuratMessage::query()->where('surat_id', $surat->id)->whereKey($request->input('message_id'))->firstOrFail();
            $file = [$message->attachment_path, $message->attachment_original_name];
        } else {
            $file = match ($jenis) {
                'asli' => [$surat->file_path, $surat->file_original_name],
                'staff' => [$surat->staff_attachment_path, $surat->staff_attachment_original_name],
                'balasan' => [$surat->admin_response_path, $surat->admin_response_original_name],
                default => abort(404),
            };
        }

        abort_unless($file[0] && Storage::disk('local')->exists($file[0]), 404);

        return [$file[0], $file[1] ?: basename($file[0]), $surat];
    }

    private function visibleDocument(Request $request, StoredDocument $document): StoredDocument
    {
        return StoredDocument::query()->visibleFor($request->user(), $this->letterPrefix($request->user()))->whereKey($document->id)->firstOrFail();
    }

    private function letterPrefix(User $user): string
    {
        return match (true) {
            $user->hasAnyRole(['admin_koni', 'ketua_koni']) => 'admin',
            $user->hasRole('sekretaris_koni') => 'sekretaris',
            $user->hasRole('staff_koni') => 'staff',
            default => 'cabor',
        };
    }

    private function layoutFor(User $user): string
    {
        return match (true) {
            $user->hasAnyRole(['admin_koni', 'ketua_koni']) => 'layouts.admin',
            $user->hasRole('sekretaris_koni') => 'layouts.sekretaris',
            $user->hasRole('staff_koni') => 'layouts.staff',
            default => 'layouts.cabor',
        };
    }
}
