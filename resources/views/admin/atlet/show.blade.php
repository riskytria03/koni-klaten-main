@extends(match ($routePrefix) {
    'staff' => 'layouts.staff',
    'cabor' => 'layouts.cabor',
    default => 'layouts.admin',
})

@section('title', 'Detail Atlet')
@section('heading', 'Detail Atlet')

@section('content')

    <div class="mx-auto max-w-5xl space-y-6">

        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <a
                href="{{ route($routePrefix.'.atlet.index') }}"
                class="text-sm font-semibold text-red-600 hover:underline">
                ← Kembali ke daftar atlet
            </a>

            @if($routePrefix !== 'staff')
                <a
                    href="{{ route($routePrefix === 'cabor' ? 'cabor.atlet.edit' : 'admin.atlet.edit', $atlet) }}"
                    class="rounded-xl bg-yellow-50 px-5 py-3 text-center text-sm font-bold text-yellow-700 hover:bg-yellow-100">
                    Edit Data Atlet
                </a>
            @endif
        </div>

        <section class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
            <div class="flex flex-col gap-5 border-b border-gray-100 p-6 sm:flex-row sm:items-center sm:p-8">
                @if($atlet->foto_path)
                    <img
                        src="{{ asset('storage/'.$atlet->foto_path) }}"
                        alt="Foto {{ $atlet->nama_lengkap }}"
                        class="h-24 w-24 rounded-2xl border border-gray-200 object-cover">
                @else
                    <div class="flex h-24 w-24 items-center justify-center rounded-2xl bg-red-50 text-3xl font-black text-red-600">
                        {{ strtoupper(substr($atlet->nama_lengkap, 0, 1)) }}
                    </div>
                @endif

                <div>
                    <h2 class="text-2xl font-black text-gray-900">{{ $atlet->nama_lengkap }}</h2>
                    <p class="mt-1 text-sm text-gray-500">{{ $atlet->cabangOlahraga?->nama ?? '-' }}</p>
                    <span class="mt-3 inline-flex rounded-full px-3 py-1 text-xs font-bold {{ $atlet->status === 'aktif' ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600' }}">
                        {{ ucfirst($atlet->status) }}
                    </span>
                </div>
            </div>

            <div class="space-y-8 p-6 sm:p-8">
                <section>
                    <h3 class="mb-4 border-b border-gray-100 pb-3 font-black text-gray-900">Biodata</h3>
                    <dl class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-semibold text-gray-500">Nama Lengkap</dt>
                            <dd class="mt-1 text-sm text-gray-900">{{ $atlet->nama_lengkap }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold text-gray-500">NIK</dt>
                            <dd class="mt-1 text-sm text-gray-900">{{ $atlet->nik ?: '-' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold text-gray-500">Cabang Olahraga</dt>
                            <dd class="mt-1 text-sm text-gray-900">{{ $atlet->cabangOlahraga?->nama ?? '-' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold text-gray-500">Jenis Kelamin</dt>
                            <dd class="mt-1 text-sm text-gray-900">
                                {{ $atlet->jenis_kelamin === 'L' ? 'Laki-laki' : 'Perempuan' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold text-gray-500">Tempat, Tanggal Lahir</dt>
                            <dd class="mt-1 text-sm text-gray-900">
                                {{ $atlet->tempat_lahir ?: '-' }},
                                {{ $atlet->tanggal_lahir?->format('d/m/Y') ?? '-' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold text-gray-500">Status</dt>
                            <dd class="mt-1 text-sm text-gray-900">{{ ucfirst($atlet->status) }}</dd>
                        </div>
                    </dl>
                </section>

                <section>
                    <h3 class="mb-4 border-b border-gray-100 pb-3 font-black text-gray-900">Informasi Kontak</h3>
                    <dl class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-semibold text-gray-500">Email</dt>
                            <dd class="mt-1 break-all text-sm text-gray-900">{{ $atlet->email ?: '-' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold text-gray-500">Nomor Telepon</dt>
                            <dd class="mt-1 text-sm text-gray-900">{{ $atlet->no_telepon ?: '-' }}</dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="text-xs font-semibold text-gray-500">Alamat</dt>
                            <dd class="mt-1 whitespace-pre-line text-sm text-gray-900">{{ $atlet->alamat ?: '-' }}</dd>
                        </div>
                    </dl>
                </section>

                @if($customFields->isNotEmpty())
                    <section>
                        <h3 class="mb-4 border-b border-gray-100 pb-3 font-black text-gray-900">Informasi Tambahan dan Dokumen</h3>
                        <dl class="grid gap-5 sm:grid-cols-2">
                            @foreach($customFields as $field)
                                @php($value = $customData[$field->field_key] ?? null)
                                <div>
                                    <dt class="text-xs font-semibold text-gray-500">{{ $field->label }}</dt>
                                    <dd class="mt-1 break-words text-sm text-gray-900">
                                        @if($field->type === 'file')
                                            @if(isset($downloadableDocuments[$field->field_key]))
                                                <a
                                                    href="{{ route($routePrefix.'.atlet.document', ['atlet' => $atlet, 'field' => $field->field_key]) }}"
                                                    class="inline-flex items-center gap-2 rounded-lg bg-blue-50 px-3 py-2 font-semibold text-blue-700 hover:bg-blue-100">
                                                    Unduh dokumen
                                                </a>
                                            @else
                                                <span class="text-gray-400">Dokumen belum tersedia</span>
                                            @endif
                                        @elseif(is_bool($value))
                                            {{ $value ? 'Ya' : 'Tidak' }}
                                        @else
                                            {{ is_scalar($value) && $value !== '' ? $value : '-' }}
                                        @endif
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    </section>
                @endif
            </div>
        </section>

    </div>

@endsection
