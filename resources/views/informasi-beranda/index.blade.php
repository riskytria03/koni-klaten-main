@extends($layout)

@section('title', 'Jadwal & Peminjaman Tempat')
@section('heading', 'Jadwal & Peminjaman Tempat')

@section('content')
<div class="space-y-6">
    @if(session('success'))
        <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-semibold text-green-800">{{ session('success') }}</div>
    @endif

    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <h2 class="text-xl font-black text-slate-900">Informasi beranda KONI</h2>
            <p class="mt-1 text-sm text-slate-500">Kelola jadwal penggunaan tempat latihan mingguan dan informasi peminjaman tempat untuk ditampilkan di beranda publik.</p>
        </div>
        <div class="flex flex-col gap-2 sm:flex-row">
            <a href="{{ route($routePrefix.'.informasi-beranda.create', ['jenis' => \App\Models\InformasiBeranda::TYPE_JADWAL_LATIHAN]) }}" class="rounded-xl bg-[#D71920] px-4 py-3 text-center text-sm font-bold text-white hover:bg-[#B9151B]">+ Jadwal Penggunaan Tempat Latihan</a>
            <a href="{{ route($routePrefix.'.informasi-beranda.create', ['jenis' => \App\Models\InformasiBeranda::TYPE_PEMINJAMAN_TEMPAT]) }}" class="rounded-xl border border-slate-300 bg-white px-4 py-3 text-center text-sm font-bold text-slate-700 hover:bg-slate-50">+ Peminjaman Tempat</a>
        </div>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-4">Informasi</th>
                        <th class="px-5 py-4">Periode</th>
                        <th class="px-5 py-4">Status</th>
                        <th class="px-5 py-4 text-right">Tindakan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($items as $item)
                        <tr class="align-top">
                            <td class="px-5 py-4">
                                <p class="font-bold text-slate-900">{{ $item->judul }}</p>
                                <p class="mt-1 text-xs text-slate-500">{{ $typeLabels[$item->jenis] ?? $item->jenis }} · {{ $item->lokasi }}</p>
                            </td>
                            <td class="whitespace-nowrap px-5 py-4 text-slate-600">
                                @if($item->jenis === \App\Models\InformasiBeranda::TYPE_JADWAL_LATIHAN)
                                    <span class="block">{{ collect($item->hari_latihan ?? [])->map(fn ($day) => $dayOptions[$day] ?? $day)->join(', ') }}</span>
                                    <span class="block text-xs text-slate-500">{{ substr((string) $item->waktu_mulai, 0, 5) }}–{{ substr((string) $item->waktu_selesai, 0, 5) }}</span>
                                @else
                                    {{ $item->tanggal_mulai?->translatedFormat('d M Y') }}–{{ $item->tanggal_selesai?->translatedFormat('d M Y') }}
                                @endif
                            </td>
                            <td class="px-5 py-4">
                                <span class="rounded-full px-3 py-1 text-xs font-bold {{ $item->is_published ? 'bg-green-100 text-green-800' : 'bg-slate-100 text-slate-700' }}">
                                    {{ $item->is_published ? 'Tampil di beranda' : 'Disembunyikan' }}
                                </span>
                            </td>
                            <td class="px-5 py-4">
                                <div class="flex min-w-24 flex-col items-end gap-2">
                                    <a href="{{ route($routePrefix.'.informasi-beranda.edit', $item) }}" class="text-xs font-bold text-blue-700 hover:underline">Edit</a>
                                    <form method="POST" action="{{ route($routePrefix.'.informasi-beranda.destroy', $item) }}" onsubmit="return confirm('Hapus informasi ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="text-xs font-bold text-red-700 hover:underline">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-5 py-12 text-center"><p class="font-bold text-slate-700">Belum ada informasi beranda.</p><p class="mt-1 text-sm text-slate-500">Tambahkan jadwal fitness atau informasi peminjaman tempat.</p></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-5 py-4">{{ $items->links() }}</div>
    </div>
</div>
@endsection
