@extends($layout)

@section('title', 'Arsip Dokumen')
@section('heading', 'Arsip Dokumen')

@section('content')
<div class="space-y-6">
    @if (session('success'))
        <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-semibold text-green-800">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <p class="font-bold">Periksa kembali data yang dimasukkan.</p>
            <ul class="mt-2 list-inside list-disc">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section class="rounded-2xl bg-gradient-to-r from-[#171717] to-[#3b1015] p-6 text-white shadow-sm">
        <p class="text-xs font-bold tracking-[0.2em] text-yellow-300">PENYIMPANAN TERPUSAT</p>
        <h2 class="mt-2 text-2xl font-black">Arsip Dokumen KONI</h2>
        <p class="mt-2 max-w-3xl text-sm leading-relaxed text-gray-200">Simpan dokumen dalam folder bersama. Cari nama dokumen atau folder, lalu filter berdasarkan folder tanpa menekan tombol pencarian.</p>
    </section>

    <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
        <h3 class="text-lg font-black text-gray-900">Arsip Surat Sebelumnya</h3>
        <p class="mt-1 text-sm text-gray-500">Surat yang sebelumnya diarsipkan otomatis tetap tersedia di sini. Untuk surat baru, simpan file secara manual ke folder dokumen.</p>
        <div class="mt-4 space-y-3">
            @forelse ($letters->getCollection()->groupBy(fn ($letter) => $letter->cabang_olahraga_id ?? 'koni') as $branchLetters)
                <details class="rounded-xl border border-gray-200 bg-gray-50 p-4">
                    <summary class="cursor-pointer font-bold text-gray-900">{{ $branchLetters->first()->cabangOlahraga?->nama ?? 'KONI' }}</summary>
                    <div class="mt-3 space-y-2">
                        @foreach ($branchLetters->groupBy('jenis_surat') as $jenis => $categoryLetters)
                            <details class="rounded-lg border border-gray-200 bg-white p-3">
                                <summary class="cursor-pointer text-sm font-bold text-gray-700">{{ \App\Models\Surat::jenisSuratLabels()[$jenis] ?? $jenis }}</summary>
                                <ul class="mt-3 space-y-2">
                                    @foreach ($categoryLetters as $letter)
                                        <li class="flex flex-wrap items-center justify-between gap-2 text-sm">
                                            <a class="font-semibold text-gray-900 hover:underline" href="{{ route($letterRouteBase.'.show', $letter) }}">{{ $letter->perihal }}</a>
                                            @if ($letter->file_path)
                                                <a class="font-bold text-red-600 hover:underline" href="{{ route($letterRouteBase.'.file', [$letter, 'asli']) }}">Unduh {{ $letter->file_original_name }}</a>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        @endforeach
                    </div>
                </details>
            @empty
                <p class="text-sm text-gray-500">Belum ada arsip surat sebelumnya yang dapat Anda akses.</p>
            @endforelse
        </div>
        <div class="mt-4">{{ $letters->links() }}</div>
    </section>

    <section class="grid gap-3 sm:grid-cols-3">
        @foreach ([['Folder', $stats['folders']], ['Dokumen', $stats['documents']], ['Total ukuran', number_format($stats['size'] / 1048576, 2, ',', '.').' MB']] as [$label, $value])
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm font-semibold text-gray-500">{{ $label }}</p>
                <p class="mt-2 text-2xl font-black text-gray-900">{{ $value }}</p>
            </div>
        @endforeach
    </section>

    <section class="grid gap-6 xl:grid-cols-[minmax(0,1.35fr)_minmax(18rem,.65fr)]">
        <div class="space-y-6">
            <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h3 class="text-lg font-black text-gray-900">Folder Dokumen</h3>
                        <p class="mt-1 text-sm text-gray-500">Folder bersama untuk memilah dokumen.</p>
                    </div>
                    <form method="POST" action="{{ route('arsip-dokumen.folders.store') }}" class="flex w-full flex-col gap-2 sm:w-auto sm:flex-row">
                        @csrf
                        <label class="sr-only" for="folder-name">Nama folder baru</label>
                        <input id="folder-name" name="name" value="{{ old('name') }}" required maxlength="120" placeholder="Nama folder baru" class="min-w-0 rounded-lg border-gray-300 text-sm focus:border-red-500 focus:ring-red-500">
                        <button class="shrink-0 rounded-lg bg-[#E60012] px-4 py-2.5 text-sm font-bold text-white hover:bg-red-700">+ Buat Folder</button>
                    </form>
                </div>

                @if ($folders->isEmpty())
                    <p class="mt-5 rounded-xl border border-dashed border-gray-300 bg-gray-50 px-4 py-8 text-center text-sm text-gray-500">Belum ada folder. Buat folder pertama untuk mulai menyimpan dokumen.</p>
                @else
                    <div class="mt-5 grid gap-3 sm:grid-cols-2">
                        @foreach ($folders as $folder)
                            <article class="rounded-xl border {{ $selectedFolderId === $folder->id ? 'border-red-300 bg-red-50/50' : 'border-gray-200 bg-gray-50' }} p-4">
                                <a href="{{ route('arsip-dokumen.index', ['folder_id' => $folder->id]) }}" class="flex items-start justify-between gap-3">
                                    <span class="min-w-0">
                                        <span class="block truncate font-bold text-gray-900">{{ $folder->name }}</span>
                                        <span class="mt-1 block text-xs text-gray-500">{{ $folder->documents_count }} dokumen</span>
                                    </span>
                                    <span class="shrink-0 rounded-full bg-white px-2.5 py-1 text-xs font-bold text-gray-600">Buka</span>
                                </a>
                                <details class="mt-3 border-t border-gray-200 pt-3">
                                    <summary class="cursor-pointer text-xs font-semibold text-gray-600">Kelola folder</summary>
                                    <form method="POST" action="{{ route('arsip-dokumen.folders.update', $folder) }}" class="mt-3 flex gap-2">
                                        @csrf
                                        @method('PUT')
                                        <label class="sr-only" for="folder-name-{{ $folder->id }}">Ubah nama {{ $folder->name }}</label>
                                        <input id="folder-name-{{ $folder->id }}" name="name" value="{{ $folder->name }}" required maxlength="120" class="min-w-0 flex-1 rounded-lg border-gray-300 text-xs">
                                        <button class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs font-bold text-gray-700">Simpan</button>
                                    </form>
                                    <form method="POST" action="{{ route('arsip-dokumen.folders.destroy', $folder) }}" class="mt-2">
                                        @csrf
                                        @method('DELETE')
                                        <button @disabled($folder->documents_count > 0) class="rounded-lg px-3 py-2 text-xs font-bold {{ $folder->documents_count > 0 ? 'cursor-not-allowed bg-gray-100 text-gray-400' : 'bg-red-50 text-red-700 hover:bg-red-100' }}">
                                            Hapus folder{{ $folder->documents_count > 0 ? ' setelah dokumen dipindahkan/dihapus' : '' }}
                                        </button>
                                    </form>
                                </details>
                            </article>
                        @endforeach
                    </div>
                @endif
            </section>

            <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h3 class="text-lg font-black text-gray-900">Daftar Dokumen</h3>
                        <p class="mt-1 text-sm text-gray-500">Pencarian berjalan otomatis saat Anda mengetik.</p>
                    </div>
                    <a href="{{ route('arsip-dokumen.index') }}" class="text-sm font-bold text-red-600 hover:underline">Reset filter</a>
                </div>

                <form method="GET" action="{{ route('arsip-dokumen.index') }}" data-auto-filter class="mt-5 grid gap-3 md:grid-cols-[minmax(0,1fr)_220px_auto]">
                    <label class="sr-only" for="document-search">Cari nama dokumen, folder, atau keterangan</label>
                    <input id="document-search" type="search" name="q" value="{{ $search }}" data-auto-filter-search placeholder="Cari nama dokumen, folder, atau keterangan..." class="w-full rounded-lg border-gray-300 text-sm focus:border-red-500 focus:ring-red-500">
                    <label class="sr-only" for="document-folder-filter">Filter folder</label>
                    <select id="document-folder-filter" name="folder_id" data-auto-filter-select class="w-full rounded-lg border-gray-300 text-sm focus:border-red-500 focus:ring-red-500">
                        <option value="">Semua folder</option>
                        @foreach ($folders as $folder)
                            <option value="{{ $folder->id }}" @selected($selectedFolderId === $folder->id)>{{ $folder->name }}</option>
                        @endforeach
                    </select>
                    <button class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-bold text-white">Terapkan</button>
                </form>

                <div class="mt-5 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-left text-sm">
                        <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Dokumen</th>
                                <th class="px-4 py-3">Folder</th>
                                <th class="px-4 py-3">Diunggah oleh</th>
                                <th class="px-4 py-3">Tanggal / Ukuran</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($documents as $document)
                                <tr class="align-top">
                                    <td class="px-4 py-4">
                                        <p class="font-bold text-gray-900">{{ $document->original_name }}</p>
                                        @if ($document->description)
                                            <p class="mt-1 max-w-md whitespace-pre-line text-xs text-gray-500">{{ $document->description }}</p>
                                        @endif
                                    </td>
                                    <td class="px-4 py-4 text-gray-600">{{ $document->folder->name }}</td>
                                    <td class="px-4 py-4 text-gray-600">{{ $document->uploader?->name ?? 'Pengguna tidak diketahui' }}</td>
                                    <td class="whitespace-nowrap px-4 py-4 text-gray-600">
                                        <p>{{ $document->created_at->format('d M Y') }}</p>
                                        <p class="mt-1 text-xs">{{ number_format($document->file_size / 1024, 0, ',', '.') }} KB</p>
                                    </td>
                                    <td class="px-4 py-4 text-right">
                                        <div class="flex justify-end gap-3">
                                            @if (in_array($document->mime_type, \App\Models\StoredDocument::PREVIEWABLE_MIME_TYPES, true))
                                                <a href="{{ route('arsip-dokumen.documents.preview', $document) }}" target="_blank" rel="noopener noreferrer" class="font-bold text-gray-700 hover:text-red-700 hover:underline">Buka</a>
                                            @endif
                                            <a href="{{ route('arsip-dokumen.documents.download', $document) }}" class="font-bold text-red-600 hover:underline">Unduh</a>
                                            <form method="POST" action="{{ route('arsip-dokumen.documents.destroy', $document) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button class="font-bold text-gray-500 hover:text-red-700">Hapus</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-4 py-10 text-center text-sm text-gray-500">Belum ada dokumen yang sesuai dengan pencarian atau folder.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="mt-5">{{ $documents->links() }}</div>
            </section>
        </div>

        <aside class="h-fit rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
            <h3 class="text-lg font-black text-gray-900">Unggah Dokumen</h3>
            <p class="mt-1 text-sm text-gray-500">File tersimpan privat. PDF dan gambar dapat dibuka langsung; dokumen Office dapat diunduh setelah login.</p>
            <form method="POST" action="{{ route('arsip-dokumen.documents.store') }}" enctype="multipart/form-data" class="mt-5 space-y-4" data-create-folder>
                @csrf
                <div>
                    <label for="upload-folder" class="mb-1.5 block text-sm font-semibold text-gray-700">Folder</label>
                    <select id="upload-folder" name="folder_id" data-folder-select class="w-full rounded-lg border-gray-300 text-sm focus:border-red-500 focus:ring-red-500">
                        <option value="">Pilih folder</option>
                        @foreach ($folders as $folder)
                            <option value="{{ $folder->id }}" @selected(old('folder_id', $selectedFolderId) == $folder->id)>{{ $folder->name }}</option>
                        @endforeach
                        <option value="__new" @selected(old('folder_id') === '__new')>+ Buat folder baru</option>
                    </select>
                </div>
                <div data-new-folder class="hidden">
                    <label for="new-folder-name" class="mb-1.5 block text-sm font-semibold text-gray-700">Nama folder baru</label>
                    <input id="new-folder-name" type="text" name="new_folder_name" value="{{ old('new_folder_name') }}" maxlength="120" placeholder="Contoh: Surat Keputusan" class="w-full rounded-lg border-gray-300 text-sm focus:border-red-500 focus:ring-red-500">
                </div>
                <div>
                    <label for="document-file" class="mb-1.5 block text-sm font-semibold text-gray-700">File</label>
                    <input id="document-file" type="file" name="file" required accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png" class="block w-full rounded-lg border border-gray-300 bg-white text-sm text-gray-700 file:mr-3 file:border-0 file:bg-gray-100 file:px-3 file:py-2">
                    <p class="mt-1.5 text-xs text-gray-500">PDF, Word, Excel, PowerPoint, JPG, atau PNG. Maksimal 10 MB.</p>
                </div>
                <div>
                    <label for="document-description" class="mb-1.5 block text-sm font-semibold text-gray-700">Keterangan (opsional)</label>
                    <textarea id="document-description" name="description" rows="3" maxlength="1000" class="w-full rounded-lg border-gray-300 text-sm focus:border-red-500 focus:ring-red-500">{{ old('description') }}</textarea>
                </div>
                <button @disabled($folders->isEmpty()) class="w-full rounded-lg bg-[#E60012] px-4 py-3 text-sm font-bold text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:bg-gray-300">Simpan Dokumen</button>
            </form>
        </aside>
    </section>
</div>
@endsection
