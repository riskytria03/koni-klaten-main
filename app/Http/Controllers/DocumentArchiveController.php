<?php

namespace App\Http\Controllers;

use App\Models\DocumentFolder;
use App\Models\StoredDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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
        $documentsQuery = StoredDocument::query()->with(['folder', 'uploader']);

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

        return view('arsip-dokumen.index', [
            'layout' => $this->layoutFor($request->user()),
            'documents' => $documents,
            'folders' => DocumentFolder::query()->withCount('documents')->orderBy('name')->get(),
            'search' => $search,
            'selectedFolderId' => $folderId === null ? null : (int) $folderId,
            'stats' => [
                'folders' => DocumentFolder::query()->count(),
                'documents' => StoredDocument::query()->count(),
                'size' => StoredDocument::query()->sum('file_size'),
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

    public function preview(StoredDocument $storedDocument): StreamedResponse
    {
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

    public function download(StoredDocument $storedDocument): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($storedDocument->file_path), 404);

        return Storage::disk('local')->download(
            $storedDocument->file_path,
            $storedDocument->original_name,
        );
    }

    public function destroyDocument(StoredDocument $storedDocument): RedirectResponse
    {
        $disk = Storage::disk('local');

        if ($disk->exists($storedDocument->file_path) && ! $disk->delete($storedDocument->file_path)) {
            throw new RuntimeException('Dokumen gagal dihapus dari penyimpanan.');
        }

        DB::transaction(fn (): bool => $storedDocument->delete());

        return redirect()
            ->route('arsip-dokumen.index', ['folder_id' => $storedDocument->folder_id])
            ->with('success', 'Dokumen berhasil dihapus.');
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
