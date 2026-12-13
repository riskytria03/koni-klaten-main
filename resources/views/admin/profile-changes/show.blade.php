@extends('layouts.admin')

@section('title', 'Detail Pengajuan Biodata')
@section('heading', 'Detail Pengajuan Biodata')

@section('content')
@php
    $fields = [
        'nama_lengkap' => 'Nama Lengkap',
        'jenis_kelamin' => 'Jenis Kelamin',
        'tempat_lahir' => 'Tempat Lahir',
        'tanggal_lahir' => 'Tanggal Lahir',
        'alamat' => 'Alamat',
        'no_telepon' => 'Nomor Telepon',
        'email' => 'Email Kontak',
        'pendidikan_terakhir' => 'Pendidikan Terakhir',
        'spesialisasi' => 'Spesialisasi',
        'sertifikasi' => 'Sertifikasi',
        'pengalaman_tahun' => 'Pengalaman (Tahun)',
    ];

    $isPending = $changeRequest->status === 'pending';
@endphp

<div class="mx-auto max-w-6xl space-y-6">

    <a href="{{ route('admin.profile-changes.index') }}"
       class="text-sm font-bold text-red-600 hover:underline">
        ← Kembali ke pengajuan
    </a>

    <section class="rounded-xl border border-gray-200 bg-white p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-red-600">
                    Pengajuan {{ ucfirst($changeRequest->entity_type) }}
                </p>
                <h2 class="mt-2 text-xl font-black">
                    {{ $profile->nama_lengkap }}
                </h2>
                <p class="mt-1 text-sm text-gray-500">
                    Cabang olahraga:
                    {{ $profile->cabangOlahraga?->nama ?? '-' }}
                </p>
                <p class="mt-1 text-xs text-gray-400">
                    Diajukan {{ $changeRequest->created_at->format('d/m/Y H:i') }}
                </p>
            </div>

            <span class="rounded-full px-4 py-2 text-xs font-bold
                {{ $changeRequest->status === 'pending'
                    ? 'bg-yellow-100 text-yellow-800'
                    : ($changeRequest->status === 'approved'
                        ? 'bg-green-100 text-green-800'
                        : 'bg-red-100 text-red-800') }}">
                {{ ucfirst($changeRequest->status) }}
            </span>
        </div>
    </section>

    <section class="overflow-hidden rounded-xl border border-gray-200 bg-white">
        <div class="border-b border-gray-100 p-5">
            <h3 class="font-black">Perbandingan Biodata</h3>
            <p class="mt-1 text-xs text-gray-500">
                Periksa data saat ini dan data yang diajukan.
            </p>
        </div>

        <div class="grid gap-5 p-5 md:grid-cols-2">
            <div>
                <h4 class="mb-4 font-bold text-gray-700">
                    Biodata Saat Ini
                </h4>

                <div class="space-y-3">
                    @foreach($fields as $key => $label)
                        @if($key !== 'pendidikan_terakhir' || $changeRequest->entity_type === 'pelatih')
                            <div class="border-b border-gray-100 pb-2">
                                <p class="text-xs text-gray-500">{{ $label }}</p>
                                <p class="mt-1 text-sm font-semibold">
                                    {{ data_get($profile, $key) ?: '-' }}
                                </p>
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>

            <div>
                <h4 class="mb-4 font-bold text-blue-700">
                    Biodata yang Diajukan
                </h4>

                <div class="space-y-3">
                    @foreach($fields as $key => $label)
                        @if($key !== 'pendidikan_terakhir' || $changeRequest->entity_type === 'pelatih')
                            @php
                                $newValue = data_get($submitted, $key);
                                $oldValue = data_get($profile, $key);
                                $changed = (string)($newValue ?? '') !== (string)($oldValue ?? '');
                            @endphp

                            <div class="border-b border-gray-100 pb-2">
                                <p class="text-xs text-gray-500">{{ $label }}</p>
                                <p class="mt-1 text-sm font-semibold
                                    {{ $changed ? 'text-blue-700' : 'text-gray-700' }}">
                                    {{ is_scalar($newValue) && $newValue !== ''
                                        ? $newValue
                                        : ($key === 'tanggal_lahir' ? '-' : '-') }}
                                    @if($changed)
                                        <span class="ml-1 text-xs font-bold">(Berubah)</span>
                                    @endif
                                </p>
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    <section class="rounded-xl border border-gray-200 bg-white p-5">
        <h3 class="mb-4 font-black">Informasi Tambahan</h3>

        @forelse($customFields as $field)
            @php
                $oldValue = data_get(
                    $profile->custom_data ?? [],
                    $field->field_key
                );

                $newValue = data_get(
                    $submitted,
                    'custom_data.'.$field->field_key
                );

                $isFile = $field->type === 'file';
            @endphp

            <div class="grid gap-3 border-b border-gray-100 py-4 sm:grid-cols-3">

                <p class="text-sm font-semibold text-gray-600">
                    {{ $field->label }}
                </p>

                <div class="text-sm text-gray-500">
                    Lama:
                    @if($isFile && is_string($oldValue) && $oldValue)
                        <span class="font-semibold">Dokumen tersimpan</span>
                    @else
                        {{ is_scalar($oldValue) ? ($oldValue ?: '-') : '-' }}
                    @endif
                </div>

                <div class="text-sm">
                    <p class="font-semibold text-blue-700">Data Pengajuan:</p>

                    @if($isFile)
                        @if(is_string($newValue) &&
                            str_starts_with(
                                $newValue,
                                'profile-change-requests/'.$changeRequest->entity_type.'/'
                            ))

                            <a href="{{ route(
                                'admin.profile-changes.document',
                                [$changeRequest, $field->field_key]
                            ) }}"
                            class="mt-2 inline-flex rounded-lg bg-blue-600 px-3 py-2 text-xs font-bold text-white hover:bg-blue-700">
                                Unduh Dokumen
                            </a>

                        @else
                            <span class="text-gray-500">
                                Tidak ada dokumen baru.
                            </span>
                        @endif
                    @else
                        {{ is_scalar($newValue) ? ($newValue ?: '-') : '-' }}
                    @endif
                </div>
            </div>
        @empty
            <p class="text-sm text-gray-500">
                Tidak ada field tambahan.
            </p>
        @endforelse
    </section>

    @if($changeRequest->review_notes)
        <section class="rounded-xl border border-gray-200 bg-white p-5">
            <h3 class="font-black">Catatan Pemeriksaan</h3>
            <p class="mt-2 text-sm text-gray-600">
                {{ $changeRequest->review_notes }}
            </p>
            <p class="mt-2 text-xs text-gray-400">
                Pemeriksa: {{ $changeRequest->reviewer?->name ?? '-' }}
            </p>
        </section>
    @endif

    @if($isPending)
        <section class="rounded-xl border border-gray-200 bg-white p-5">
            <h3 class="font-black">Keputusan Admin KONI</h3>
            <p class="mt-1 text-sm text-gray-500">
                Periksa seluruh perubahan sebelum memberikan keputusan.
            </p>

            <form method="POST"
                  action="{{ route('admin.profile-changes.decide', $changeRequest) }}"
                  class="mt-5 space-y-4">
                @csrf

                <div>
                    <label class="mb-2 block text-sm font-bold">
                        Catatan Admin
                    </label>
                    <textarea name="review_notes"
                              rows="3"
                              maxlength="3000"
                              class="w-full rounded-lg border-gray-300 text-sm"
                              placeholder="Wajib diisi jika pengajuan ditolak...">{{ old('review_notes') }}</textarea>
                    @error('review_notes')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex flex-wrap gap-3">
                    <button type="submit"
                            name="decision"
                            value="approved"
                            onclick="return confirm('Setujui perubahan biodata ini?')"
                            class="rounded-lg bg-green-600 px-5 py-3 text-sm font-bold text-white">
                        Setujui Perubahan
                    </button>

                    <button type="submit"
                            name="decision"
                            value="rejected"
                            onclick="return confirm('Tolak pengajuan biodata ini?')"
                            class="rounded-lg bg-red-600 px-5 py-3 text-sm font-bold text-white">
                        Tolak Pengajuan
                    </button>
                </div>
            </form>
        </section>
    @endif

</div>
@endsection
