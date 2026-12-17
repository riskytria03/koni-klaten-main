@php
    $isEdit = $item->exists;
    $formAction = $isEdit
        ? route($routePrefix.'.informasi-beranda.update', $item)
        : route($routePrefix.'.informasi-beranda.store');
    $selectedDays = old('hari_latihan', $item->hari_latihan ?? []);
    $selectedDays = is_array($selectedDays) ? $selectedDays : [];
@endphp

<form method="POST" action="{{ $formAction }}" class="space-y-5">
    @csrf
    @if($isEdit)
        @method('PUT')
    @else
        <input type="hidden" name="jenis" value="{{ $item->jenis }}">
    @endif

    <div>
        <label for="judul" class="mb-1 block text-sm font-bold text-slate-700">
            {{ $item->jenis === \App\Models\InformasiBeranda::TYPE_JADWAL_LATIHAN ? 'Nama jadwal / keterangan' : 'Nama kegiatan / keperluan' }}
            <span class="text-red-600">*</span>
        </label>
        <input id="judul" name="judul" required maxlength="180" value="{{ old('judul', $item->judul) }}" class="w-full rounded-lg border-slate-300 text-sm focus:border-red-500 focus:ring-red-500">
        @error('judul')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
    </div>

    <div class="grid gap-5 sm:grid-cols-2">
        <div>
            <label for="lokasi" class="mb-1 block text-sm font-bold text-slate-700">Lokasi <span class="text-red-600">*</span></label>
            @if($item->jenis === \App\Models\InformasiBeranda::TYPE_JADWAL_LATIHAN)
                <select id="lokasi" name="lokasi" required class="w-full rounded-lg border-slate-300 text-sm focus:border-red-500 focus:ring-red-500">
                    @foreach(['Saroga 1', 'Saroga 2'] as $location)
                        <option value="{{ $location }}" @selected(old('lokasi', $item->lokasi) === $location)>{{ $location }}</option>
                    @endforeach
                </select>
            @else
                <input id="lokasi" name="lokasi" required maxlength="180" value="{{ old('lokasi', $item->lokasi) }}" placeholder="Contoh: GOR KONI Klaten" class="w-full rounded-lg border-slate-300 text-sm focus:border-red-500 focus:ring-red-500">
            @endif
            @error('lokasi')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>

        <div>
            <label for="tanggal_mulai" class="mb-1 block text-sm font-bold text-slate-700">
                {{ $item->jenis === \App\Models\InformasiBeranda::TYPE_JADWAL_LATIHAN ? 'Tanggal awal minggu' : 'Tanggal mulai peminjaman' }}
                <span class="text-red-600">*</span>
            </label>
            <input type="date" id="tanggal_mulai" name="tanggal_mulai" required value="{{ old('tanggal_mulai', $item->tanggal_mulai?->format('Y-m-d')) }}" class="w-full rounded-lg border-slate-300 text-sm">
            @if($item->jenis === \App\Models\InformasiBeranda::TYPE_JADWAL_LATIHAN)
                <p class="mt-1 text-xs text-slate-500">Periode jadwal otomatis berlaku selama 7 hari.</p>
            @endif
            @error('tanggal_mulai')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
    </div>

    @if($item->jenis === \App\Models\InformasiBeranda::TYPE_JADWAL_LATIHAN)
        <fieldset>
            <legend class="mb-2 block text-sm font-bold text-slate-700">Hari latihan <span class="text-red-600">*</span></legend>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                @foreach($dayOptions as $day => $label)
                    <label class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-700">
                        <input type="checkbox" name="hari_latihan[]" value="{{ $day }}" @checked(in_array($day, $selectedDays, true)) class="rounded border-slate-300 text-[#D71920] focus:ring-red-500">
                        {{ $label }}
                    </label>
                @endforeach
            </div>
            @error('hari_latihan')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            @error('hari_latihan.*')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </fieldset>

        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label for="waktu_mulai" class="mb-1 block text-sm font-bold text-slate-700">Waktu mulai <span class="text-red-600">*</span></label>
                <input type="time" id="waktu_mulai" name="waktu_mulai" required value="{{ old('waktu_mulai', $item->waktu_mulai ? substr($item->waktu_mulai, 0, 5) : '') }}" class="w-full rounded-lg border-slate-300 text-sm">
                @error('waktu_mulai')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="waktu_selesai" class="mb-1 block text-sm font-bold text-slate-700">Waktu selesai <span class="text-red-600">*</span></label>
                <input type="time" id="waktu_selesai" name="waktu_selesai" required value="{{ old('waktu_selesai', $item->waktu_selesai ? substr($item->waktu_selesai, 0, 5) : '') }}" class="w-full rounded-lg border-slate-300 text-sm">
                @error('waktu_selesai')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
        </div>
    @else
        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label for="tanggal_selesai" class="mb-1 block text-sm font-bold text-slate-700">Tanggal selesai <span class="text-red-600">*</span></label>
                <input type="date" id="tanggal_selesai" name="tanggal_selesai" required value="{{ old('tanggal_selesai', $item->tanggal_selesai?->format('Y-m-d')) }}" class="w-full rounded-lg border-slate-300 text-sm">
                <p class="mt-1 text-xs text-slate-500">Masa peminjaman maksimal satu bulan.</p>
                @error('tanggal_selesai')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="waktu_mulai" class="mb-1 block text-sm font-bold text-slate-700">Jam mulai</label>
                    <input type="time" id="waktu_mulai" name="waktu_mulai" value="{{ old('waktu_mulai', $item->waktu_mulai ? substr($item->waktu_mulai, 0, 5) : '') }}" class="w-full rounded-lg border-slate-300 text-sm">
                    @error('waktu_mulai')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="waktu_selesai" class="mb-1 block text-sm font-bold text-slate-700">Jam selesai</label>
                    <input type="time" id="waktu_selesai" name="waktu_selesai" value="{{ old('waktu_selesai', $item->waktu_selesai ? substr($item->waktu_selesai, 0, 5) : '') }}" class="w-full rounded-lg border-slate-300 text-sm">
                    @error('waktu_selesai')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>
    @endif

    <div>
        <label for="deskripsi" class="mb-1 block text-sm font-bold text-slate-700">Keterangan tambahan</label>
        <textarea id="deskripsi" name="deskripsi" rows="4" maxlength="5000" class="w-full rounded-lg border-slate-300 text-sm">{{ old('deskripsi', $item->deskripsi) }}</textarea>
        @error('deskripsi')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
    </div>

    <label class="flex items-start gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4">
        <input type="checkbox" name="is_published" value="1" @checked((bool) old('is_published', $item->is_published ?? true)) class="mt-0.5 rounded border-slate-300 text-[#D71920] focus:ring-red-500">
        <span><span class="block text-sm font-bold text-slate-800">Tampilkan di beranda publik</span><span class="mt-1 block text-xs text-slate-500">Matikan centang untuk menyimpan informasi tanpa menampilkannya ke pengunjung.</span></span>
    </label>
    @error('is_published')<p class="text-xs text-red-600">{{ $message }}</p>@enderror

    <div class="flex flex-col-reverse justify-between gap-3 border-t border-slate-100 pt-5 sm:flex-row sm:items-center">
        <a href="{{ route($routePrefix.'.informasi-beranda.index') }}" class="rounded-lg border border-slate-300 px-5 py-3 text-center text-sm font-bold text-slate-600 hover:bg-slate-50">Kembali</a>
        <button class="rounded-lg bg-[#D71920] px-6 py-3 text-sm font-bold text-white hover:bg-[#B9151B]">{{ $isEdit ? 'Simpan Perubahan' : 'Simpan Informasi' }}</button>
    </div>
</form>
