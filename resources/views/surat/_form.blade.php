@csrf
@if ($replyTo)
    <input type="hidden" name="jenis_surat" value="balasan">
@endif

<div class="space-y-6">
    @if ($replyTo)
        <div class="rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900">
            Surat ini merupakan balasan untuk <a class="font-bold underline" href="{{ route($routeBase.'.show', $replyTo) }}">{{ $replyTo->perihal }}</a>.
        </div>
    @endif

    @if ($letterEditorEnabled)
    <div class="rounded-xl border border-gray-200 bg-gray-50 p-4">
        <p class="text-xs font-black uppercase tracking-wide text-gray-500">Kop surat utama · dikelola Admin Master</p>
        <div class="mt-3 flex items-center gap-4">
            @if ($letterhead['logo_path'])
                <img src="{{ asset('storage/'.$letterhead['logo_path']) }}" alt="Logo KONI" class="h-16 w-16 object-contain">
            @endif
            <div>
                <p class="font-black text-gray-900">{{ $letterhead['nama_organisasi'] }}</p>
                @if ($letterhead['alamat'])
                    <p class="mt-1 whitespace-pre-line text-sm text-gray-600">{{ $letterhead['alamat'] }}</p>
                @endif
            </div>
        </div>
        <p class="mt-3 text-xs text-gray-500">Logo, nama organisasi, dan alamat utama diambil dari Pengaturan Profil KONI. Identitas unit dapat ditambahkan di bawah.</p>
    </div>
    @endif

    <div class="grid gap-5 md:grid-cols-2">
        <div class="md:col-span-2">
            <label for="perihal" class="mb-1 block text-sm font-bold text-gray-700">Perihal surat <span class="text-red-600">*</span></label>
            <input id="perihal" name="perihal" required maxlength="200" value="{{ old('perihal', $surat->perihal) }}" class="w-full rounded-lg border-gray-300 text-sm focus:border-red-500 focus:ring-red-500" placeholder="Contoh: Permohonan dukungan kegiatan">
            @error('perihal')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="jenis_surat" class="mb-1 block text-sm font-bold text-gray-700">Jenis surat <span class="text-red-600">*</span></label>
            @if ($replyTo)
                <p class="rounded-lg border border-gray-200 bg-gray-50 px-3 py-2.5 text-sm font-semibold text-gray-700">Surat Balasan</p>
            @else
                <select id="jenis_surat" name="jenis_surat" required data-letter-type class="w-full rounded-lg border-gray-300 text-sm focus:border-red-500 focus:ring-red-500">
                    @foreach (\App\Models\Surat::jenisSuratLabels() as $key => $label)
                        @continue($key === 'balasan')
                        <option value="{{ $key }}" @selected(old('jenis_surat', $surat->jenis_surat ?: 'lpj') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            @endif
            @error('jenis_surat')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="nomor_surat" class="mb-1 block text-sm font-bold text-gray-700">Nomor surat</label>
            <input id="nomor_surat" name="nomor_surat" maxlength="100" value="{{ old('nomor_surat', $surat->nomor_surat) }}" class="w-full rounded-lg border-gray-300 text-sm focus:border-red-500 focus:ring-red-500" placeholder="Opsional">
            @error('nomor_surat')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="tanggal_surat" class="mb-1 block text-sm font-bold text-gray-700">Tanggal surat <span class="text-red-600">*</span></label>
            <input id="tanggal_surat" type="date" name="tanggal_surat" required value="{{ old('tanggal_surat', $surat->tanggal_surat?->format('Y-m-d') ?? now()->toDateString()) }}" class="w-full rounded-lg border-gray-300 text-sm focus:border-red-500 focus:ring-red-500">
            @error('tanggal_surat')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
        @if ($letterEditorEnabled)
        <div>
            <label for="penerima_nama" class="mb-1 block text-sm font-bold text-gray-700">Kepada (wajib jika menulis surat)</label>
            <input id="penerima_nama" name="penerima_nama" maxlength="180" value="{{ old('penerima_nama', $surat->penerima_nama) }}" class="w-full rounded-lg border-gray-300 text-sm focus:border-red-500 focus:ring-red-500" placeholder="Nama/jabatan penerima">
            @error('penerima_nama')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
        <div class="md:col-span-2">
            <label for="penerima_alamat" class="mb-1 block text-sm font-bold text-gray-700">Alamat penerima</label>
            <textarea id="penerima_alamat" name="penerima_alamat" rows="2" maxlength="3000" class="w-full rounded-lg border-gray-300 text-sm focus:border-red-500 focus:ring-red-500" placeholder="Alamat tujuan surat">{{ old('penerima_alamat', $surat->penerima_alamat) }}</textarea>
            @error('penerima_alamat')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="unit_name" class="mb-1 block text-sm font-bold text-gray-700">Nama unit/cabang pada kop (opsional)</label>
            <input id="unit_name" name="unit_name" maxlength="180" value="{{ old('unit_name', $surat->unit_name ?: $cabor?->nama) }}" class="w-full rounded-lg border-gray-300 text-sm focus:border-red-500 focus:ring-red-500" placeholder="Contoh: Pengurus Cabang ...">
            @error('unit_name')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="unit_address" class="mb-1 block text-sm font-bold text-gray-700">Alamat unit (opsional)</label>
            <input id="unit_address" name="unit_address" maxlength="1000" value="{{ old('unit_address', $surat->unit_address) }}" class="w-full rounded-lg border-gray-300 text-sm focus:border-red-500 focus:ring-red-500" placeholder="Alamat tambahan pada kop">
            @error('unit_address')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
        @endif
        <div class="md:col-span-2">
            <label for="ringkasan" class="mb-1 block text-sm font-bold text-gray-700">Ringkasan / keterangan (opsional)</label>
            <textarea id="ringkasan" name="ringkasan" rows="3" maxlength="5000" class="w-full rounded-lg border-gray-300 text-sm focus:border-red-500 focus:ring-red-500" placeholder="Catatan untuk proses pemeriksaan">{{ old('ringkasan', $surat->ringkasan) }}</textarea>
            @error('ringkasan')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
    </div>

    @if ($letterEditorEnabled)
    <section data-letter-editor>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <label class="block text-sm font-bold text-gray-700">Isi surat (opsional jika mengunggah dokumen)</label>
                <p class="mt-1 text-xs text-gray-500">Klik area isi untuk menulis. Format yang tersedia: tebal, miring, garis bawah, dan daftar.</p>
            </div>
            <label class="text-xs font-semibold text-gray-600">
                Template isi
                <select data-template-picker class="ml-2 rounded-lg border-gray-300 py-1.5 text-xs">
                    <option value="">Pilih template</option>
                    <option value="lpj">LPJ</option>
                    <option value="proposal_permohonan">Proposal Permohonan</option>
                    <option value="peminjaman">Peminjaman</option>
                    <option value="pemberitahuan">Pemberitahuan</option>
                    <option value="permohonan_izin">Permohonan Izin</option>
                    @if ($replyTo)
                        <option value="balasan">Balasan</option>
                    @endif
                </select>
            </label>
        </div>
        @error('body_html')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        <div class="mt-3 flex flex-wrap gap-1 rounded-t-xl border border-gray-300 bg-gray-50 p-2">
            @foreach (['bold' => 'Tebal', 'italic' => 'Miring', 'underline' => 'Garis bawah', 'insertUnorderedList' => '• Daftar', 'insertOrderedList' => '1. Daftar'] as $command => $label)
                <button type="button" data-editor-command="{{ $command }}" class="rounded-md border border-gray-200 bg-white px-3 py-1.5 text-xs font-bold text-gray-700 hover:bg-gray-100">{{ $label }}</button>
            @endforeach
            <select data-editor-block class="rounded-md border-gray-200 bg-white px-2 py-1.5 text-xs text-gray-700" aria-label="Format paragraf">
                <option value="p">Paragraf</option>
                <option value="h2">Judul bagian</option>
                <option value="blockquote">Kutipan</option>
            </select>
        </div>
        <div data-letter-editor-content contenteditable="true" role="textbox" aria-multiline="true" class="min-h-[420px] rounded-b-xl border border-t-0 border-gray-300 bg-white p-6 text-sm leading-7 text-gray-800 shadow-inner focus:outline-none focus:ring-2 focus:ring-red-200">{!! $safeBodyHtml !!}</div>
        <textarea name="body_html" data-letter-editor-input class="hidden">{{ old('body_html', $safeBodyHtml) }}</textarea>
    </section>
    @endif

    <div>
        <label for="file" class="mb-1 block text-sm font-bold text-gray-700">Unggah surat keterangan{{ $letterEditorEnabled ? ' (opsional jika menulis surat)' : '' }}</label>
        @if ($surat->exists && $surat->file_original_name)
            <p class="mb-2 text-xs text-gray-500">File saat ini: {{ $surat->file_original_name }}</p>
        @endif
        <input id="file" type="file" name="file" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" class="w-full rounded-lg border border-gray-300 bg-white p-2 text-sm">
        <p class="mt-1 text-xs text-gray-500">PDF, DOC, DOCX, JPG, atau PNG. Maksimal 10 MB.</p>
        @error('file')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
    </div>
</div>

<div class="mt-6 flex flex-wrap items-center gap-2">
    <button type="submit" name="submit" value="1" class="rounded-md bg-[#E60012] px-3 py-1.5 text-xs font-bold text-white hover:bg-red-700">Kirim Langsung ke Staff</button>
    <button type="submit" name="submit" value="0" class="rounded-md border border-gray-300 px-3 py-1.5 text-xs font-bold text-gray-700 hover:bg-gray-50">Simpan Draft</button>
    <a href="{{ route($routeBase.'.index') }}" class="rounded-md border border-gray-300 px-3 py-1.5 text-xs font-bold text-gray-600 hover:bg-gray-50">Batal</a>
</div>
