@extends('layouts.admin')

@section('title', 'Tampilan Dashboard')
@section('heading', 'Tampilan Dashboard')

@section('content')
<div class="mx-auto max-w-6xl space-y-6">
    @if(session('success'))
        <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-semibold text-green-800">{{ session('success') }}</div>
    @endif

    <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm sm:p-7">
        <div class="mb-6">
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-red-600">Personalisasi panel</p>
            <h2 class="mt-2 text-xl font-black">Latar setiap dashboard</h2>
            <p class="mt-1 text-sm text-gray-500">Atur gambar sambutan untuk setiap role. Latar bawaan bertema atlet; gambar yang diunggah menggantikannya pada dashboard terkait.</p>
        </div>

        <form method="POST" action="{{ route('admin.dashboard-appearance.update') }}" enctype="multipart/form-data" class="space-y-5">
            @csrf
            @method('PUT')
            <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
                @foreach($dashboardOptions as $key => $label)
                    @php($currentBackdropPath = $settings->backdropPathFor($key))
                    @php($backdropInputName = $key === 'admin_koni' ? 'backdrop' : 'dashboard_backdrops['.$key.']')
                    @php($removeInputName = $key === 'admin_koni' ? 'remove_backdrop' : 'remove_dashboard_backdrops['.$key.']')
                    @php($backdropErrorKey = $key === 'admin_koni' ? 'backdrop' : 'dashboard_backdrops.'.$key)

                    <article class="overflow-hidden rounded-xl border border-gray-200 bg-white">
                        <img
                            src="{{ $currentBackdropPath ? asset('storage/'.$currentBackdropPath) : asset('images/dashboard-sports-backdrop.svg') }}"
                            alt="Pratinjau latar {{ $label }}"
                            class="h-36 w-full object-cover"
                            style="object-position: {{ $settings->background_position }}"
                        >
                        <div class="space-y-3 p-4">
                            <h3 class="font-bold text-gray-900">{{ $label }}</h3>
                            <label for="backdrop-{{ $key }}" class="block text-xs font-semibold text-gray-600">Unggah gambar untuk dashboard ini</label>
                            <input
                                id="backdrop-{{ $key }}"
                                type="file"
                                name="{{ $backdropInputName }}"
                                accept=".jpg,.jpeg,.png,.webp"
                                class="w-full rounded-lg border border-gray-300 bg-gray-50 p-2 text-xs"
                            >
                            @error($backdropErrorKey)<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                            @if($currentBackdropPath)
                                <label class="flex items-center gap-2 text-xs font-semibold text-red-700">
                                    <input type="hidden" name="{{ $removeInputName }}" value="0">
                                    <input type="checkbox" name="{{ $removeInputName }}" value="1" class="rounded border-red-300 text-red-600">
                                    Hapus gambar khusus
                                </label>
                            @else
                                <p class="text-xs text-gray-500">Menggunakan latar olahraga bawaan.</p>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="overlay_opacity" class="mb-2 block text-sm font-bold">Kegelapan lapisan <span id="opacity-value">{{ $settings->overlay_opacity }}%</span></label>
                    <input id="overlay_opacity" type="range" name="overlay_opacity" min="15" max="85" value="{{ old('overlay_opacity', $settings->overlay_opacity) }}" class="w-full accent-red-600">
                    <p class="mt-1 text-xs text-gray-500">Berlaku untuk semua dashboard. Nilai lebih tinggi membuat lapisan lebih gelap dan teks lebih kontras.</p>
                    @error('overlay_opacity')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="background_position" class="mb-2 block text-sm font-bold">Posisi gambar</label>
                    <select id="background_position" name="background_position" class="w-full rounded-lg border-gray-300 text-sm">
                        <option value="center" @selected(old('background_position', $settings->background_position) === 'center')>Tengah</option>
                        <option value="top" @selected(old('background_position', $settings->background_position) === 'top')>Atas</option>
                        <option value="bottom" @selected(old('background_position', $settings->background_position) === 'bottom')>Bawah</option>
                    </select>
                    @error('background_position')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="flex flex-wrap gap-3 border-t border-gray-100 pt-5">
                <button class="rounded-lg bg-[#E60012] px-5 py-3 text-sm font-bold text-white hover:bg-red-700">Simpan Tampilan</button>
                <a href="{{ route('dashboard.admin-koni') }}" class="rounded-lg border border-gray-300 px-5 py-3 text-sm font-bold text-gray-700">Lihat Dashboard</a>
            </div>
        </form>
    </section>
</div>

<script>
    (() => {
        const slider = document.getElementById('overlay_opacity');
        const output = document.getElementById('opacity-value');
        slider.addEventListener('input', () => output.textContent = `${slider.value}%`);
    })();
</script>
@endsection
