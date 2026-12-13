@extends('layouts.admin')

@section('title', 'Pengajuan Biodata')
@section('heading', 'Persetujuan Perubahan Biodata')

@section('content')
<div class="space-y-6">

    <div class="rounded-xl border border-gray-200 bg-white p-5">
        <h2 class="text-lg font-black">Pengajuan Biodata</h2>
        <p class="mt-1 text-sm text-gray-500">
            Periksa dan proses perubahan biodata atlet maupun pelatih.
        </p>

        <div class="mt-5 flex flex-wrap gap-2">
            @foreach([
                'pending' => 'Menunggu',
                'approved' => 'Disetujui',
                'rejected' => 'Ditolak',
            ] as $key => $label)
                <a href="{{ route('admin.profile-changes.index', ['status' => $key]) }}"
                   class="rounded-lg px-4 py-2 text-sm font-bold
                   {{ $status === $key ? 'bg-red-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                    {{ $label }}
                </a>
            @endforeach
        </div>
    </div>

    @if(session('success'))
        <div class="rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-700">
            {{ session('success') }}
        </div>
    @endif

    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white">

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-5 py-4">Pengaju</th>
                        <th class="px-5 py-4">Jenis Profil</th>
                        <th class="px-5 py-4">Tanggal</th>
                        <th class="px-5 py-4">Status</th>
                        <th class="px-5 py-4 text-right">Aksi</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-100">
                    @forelse($requests as $item)
                        <tr>
                            <td class="px-5 py-4">
                                <p class="font-bold text-gray-900">
                                    {{ $item->user?->name ?? 'Pengguna tidak ditemukan' }}
                                </p>
                                <p class="mt-1 text-xs text-gray-500">
                                    ID Profil: {{ $item->entity_id }}
                                </p>
                            </td>

                            <td class="px-5 py-4">
                                {{ ucfirst($item->entity_type) }}
                            </td>

                            <td class="px-5 py-4 text-gray-600">
                                {{ $item->created_at?->format('d/m/Y H:i') }}
                            </td>

                            <td class="px-5 py-4">
                                @if($item->status === 'pending')
                                    <span class="rounded-full bg-yellow-100 px-3 py-1 text-xs font-bold text-yellow-800">
                                        Menunggu
                                    </span>
                                @elseif($item->status === 'approved')
                                    <span class="rounded-full bg-green-100 px-3 py-1 text-xs font-bold text-green-800">
                                        Disetujui
                                    </span>
                                @else
                                    <span class="rounded-full bg-red-100 px-3 py-1 text-xs font-bold text-red-800">
                                        Ditolak
                                    </span>
                                @endif
                            </td>

                            <td class="px-5 py-4 text-right">
                                <a href="{{ route('admin.profile-changes.show', $item) }}"
                                   class="inline-block rounded-lg bg-gray-900 px-4 py-2 text-xs font-bold text-white hover:bg-gray-700">
                                    Periksa
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-12 text-center text-gray-500">
                                Belum ada pengajuan pada kategori ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="border-t border-gray-100 p-4">
            {{ $requests->links() }}
        </div>
    </div>
</div>
@endsection
