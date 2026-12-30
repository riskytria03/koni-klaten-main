<div class="w-full rounded-lg border border-gray-200 p-3">
    <p class="break-all text-sm font-bold text-gray-700">{{ $label }} · {{ $name }}</p>
    <div class="mt-2 flex flex-wrap items-center gap-3 text-xs font-bold">
        @if (in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['pdf', 'jpg', 'jpeg', 'png'], true))
            <a href="{{ route('arsip-dokumen.surat.preview', array_merge([$surat, $jenis], $messageId ? ['message_id' => $messageId] : [])) }}" target="_blank" rel="noopener noreferrer" class="text-gray-700 hover:underline">Buka</a>
        @endif
        <a href="{{ $downloadUrl }}" class="text-red-600 hover:underline">Unduh</a>
    </div>
    @if (! in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['pdf', 'jpg', 'jpeg', 'png'], true))
        <p class="mt-2 text-xs text-gray-500">Unduh file untuk membukanya di aplikasi yang sesuai.</p>
    @endif
    @if ($folders->isNotEmpty())
        <form method="POST" action="{{ route('arsip-dokumen.surat.store', [$surat, $jenis]) }}" class="mt-3 flex flex-wrap gap-2">
            @csrf
            @if ($messageId)
                <input type="hidden" name="message_id" value="{{ $messageId }}">
            @endif
            <label class="sr-only" for="folder-{{ $jenis }}-{{ $messageId ?? 'surat' }}">Pilih folder arsip</label>
            <select id="folder-{{ $jenis }}-{{ $messageId ?? 'surat' }}" name="folder_id" required class="min-w-0 rounded-lg border-gray-300 text-xs">
                <option value="">Pilih folder arsip</option>
                @foreach ($folders as $folder)
                    <option value="{{ $folder->id }}">{{ $folder->name }}</option>
                @endforeach
            </select>
            <button class="rounded-lg border border-gray-300 px-3 py-2 text-xs font-bold text-gray-700">Simpan di Folder</button>
        </form>
    @else
        <p class="mt-2 text-xs text-gray-500">Buat folder terlebih dahulu di <a class="font-bold underline" href="{{ route('arsip-dokumen.index') }}">Arsip Dokumen</a>.</p>
    @endif
</div>
