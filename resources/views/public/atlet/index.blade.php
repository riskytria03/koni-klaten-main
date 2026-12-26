@extends('layouts.public')
@section('title', 'Atlet dan Pelatih')
@section('content')
    <section class="public-page-hero text-white">
        <div class="mx-auto max-w-7xl px-4 py-14 sm:px-6 lg:px-8 lg:py-16">
            <h1 class="website-hero-title text-3xl font-black sm:text-4xl">Atlet dan Pelatih KONI Klaten</h1>
            <p class="website-hero-description mt-3 text-sm">Temukan atlet dan pelatih berdasarkan nama dan cabang olahraganya.</p>
        </div>
    </section>

    <section class="website-section-surface mx-auto w-full max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
        <h2 id="daftar-atlet" class="website-section-title mb-7 text-2xl font-black">Daftar Atlet</h2>
        <form method="GET" action="{{ route('public.atlet.index') }}#daftar-atlet" class="mb-8 flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-4 sm:flex-row">
            @if($coachSearch !== '')<input type="hidden" name="pelatih_q" value="{{ $coachSearch }}">@endif
            @if($pelatihs->currentPage() > 1)<input type="hidden" name="pelatih_page" value="{{ $pelatihs->currentPage() }}">@endif
            <label for="q" class="sr-only">Cari nama atlet</label>
            <input id="q" name="q" value="{{ $search }}" type="search" placeholder="Cari nama atlet" class="min-w-0 flex-1 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm outline-none transition focus:border-red-400 focus:ring-2 focus:ring-red-100">
            <button type="submit" class="website-page-button rounded-xl px-6 py-3 text-sm font-bold">Cari Atlet</button>
            @if($search !== '')
                <a href="{{ route('public.atlet.index', array_filter(['pelatih_q' => $coachSearch, 'pelatih_page' => $pelatihs->currentPage() > 1 ? $pelatihs->currentPage() : null], fn ($value) => $value !== '' && $value !== null)) }}#daftar-atlet" class="rounded-xl border border-slate-200 px-5 py-3 text-center text-sm font-bold text-slate-600 hover:bg-slate-50">Reset Atlet</a>
            @endif
        </form>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @forelse($atlets as $atlet)
                <article class="flex items-center gap-4 rounded-2xl border border-slate-200 bg-white p-4">
                    <div class="flex h-14 w-14 shrink-0 items-center justify-center overflow-hidden rounded-full bg-slate-100 text-lg font-black text-slate-500">
                        @if($atlet->foto_path)
                            <img src="{{ asset('storage/'.$atlet->foto_path) }}" alt="Foto {{ $atlet->nama_lengkap }}" class="h-full w-full object-cover">
                        @else
                            {{ strtoupper(substr($atlet->nama_lengkap, 0, 1)) }}
                        @endif
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-sm font-bold text-slate-900">{{ $atlet->nama_lengkap }}</h3>
                        <p class="mt-1 text-xs text-slate-500">{{ $atlet->cabangOlahraga->nama }}</p>
                    </div>
                </article>
            @empty
                <p class="col-span-full rounded-xl bg-white p-5 text-sm text-slate-500">Atlet tidak ditemukan.</p>
            @endforelse
        </div>
        <div class="mt-8">{{ $atlets->links() }}</div>

        <h2 id="daftar-pelatih" class="website-section-title mb-7 mt-8 text-2xl font-black">Daftar Pelatih</h2>
        <form method="GET" action="{{ route('public.atlet.index') }}#daftar-pelatih" class="mb-8 flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-4 sm:flex-row">
            @if($search !== '')<input type="hidden" name="q" value="{{ $search }}">@endif
            @if($atlets->currentPage() > 1)<input type="hidden" name="page" value="{{ $atlets->currentPage() }}">@endif
            <label for="pelatih_q" class="sr-only">Cari nama pelatih</label>
            <input id="pelatih_q" name="pelatih_q" value="{{ $coachSearch }}" type="search" placeholder="Cari nama pelatih" class="min-w-0 flex-1 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm outline-none transition focus:border-red-400 focus:ring-2 focus:ring-red-100">
            <button type="submit" class="website-page-button rounded-xl px-6 py-3 text-sm font-bold">Cari Pelatih</button>
            @if($coachSearch !== '')
                <a href="{{ route('public.atlet.index', array_filter(['q' => $search, 'page' => $atlets->currentPage() > 1 ? $atlets->currentPage() : null], fn ($value) => $value !== '' && $value !== null)) }}#daftar-pelatih" class="rounded-xl border border-slate-200 px-5 py-3 text-center text-sm font-bold text-slate-600 hover:bg-slate-50">Reset Pelatih</a>
            @endif
        </form>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @forelse($pelatihs as $pelatih)
                <article class="flex items-center gap-4 rounded-2xl border border-slate-200 bg-white p-4">
                    <div class="flex h-14 w-14 shrink-0 items-center justify-center overflow-hidden rounded-full bg-slate-100 text-lg font-black text-slate-500">
                        @if($pelatih->foto_path)
                            <img src="{{ asset('storage/'.$pelatih->foto_path) }}" alt="Foto {{ $pelatih->nama_lengkap }}" class="h-full w-full object-cover">
                        @else
                            {{ strtoupper(substr($pelatih->nama_lengkap, 0, 1)) }}
                        @endif
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-sm font-bold text-slate-900">{{ $pelatih->nama_lengkap }}</h3>
                        <p class="mt-1 text-xs text-slate-500">{{ $pelatih->cabangOlahraga->nama }}</p>
                    </div>
                </article>
            @empty
                <p class="col-span-full rounded-xl bg-white p-5 text-sm text-slate-500">Pelatih tidak ditemukan.</p>
            @endforelse
        </div>
        <div class="mt-8">{{ $pelatihs->links() }}</div>
    </section>
@endsection
