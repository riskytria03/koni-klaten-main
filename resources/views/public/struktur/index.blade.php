@extends('layouts.public')
@section('title', 'Struktur Pengurus KONI')
@section('content')
@php($copy = $websitePageSections ?? [])

@if($copy['hero']['visible'] ?? true)
    @php($hero = $copy['hero'])
    <section class="public-page-hero website-managed-section text-white" style="order: {{ $hero['order'] ?? 10 }}">
        <div class="mx-auto max-w-7xl px-4 py-14 sm:px-6 lg:px-8 lg:py-16">
            @include('public.partials.managed-heading', ['sectionKey' => 'hero', 'headingTag' => 'h1'])
        </div>
    </section>
@endif

@if($copy['directory']['visible'] ?? true)
    @php($directory = $copy['directory'])
    <section class="website-managed-section website-section-surface mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8" style="order: {{ $directory['order'] ?? 20 }}">
        <div class="mb-7 flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
            @include('public.partials.managed-heading', ['sectionKey' => 'directory'])
            <div class="flex items-center gap-4"><p class="website-section-description text-sm">{{ $penguruses->count() }} pengurus aktif terdaftar</p><a href="{{ route('public.home') }}" class="website-page-accent text-sm font-bold hover:underline">← Beranda</a></div>
        </div>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @forelse($penguruses as $pengurus)
                <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm transition hover:-translate-y-1 hover:shadow-lg">
                    @if($pengurus->foto_path)
                        <a href="{{ asset('storage/'.$pengurus->foto_path) }}" target="_blank" rel="noopener noreferrer" aria-label="Lihat foto {{ $pengurus->nama_lengkap }} ukuran penuh" class="group relative block h-56 overflow-hidden bg-slate-100">
                            <img src="{{ asset('storage/'.$pengurus->foto_path) }}" alt="Foto {{ $pengurus->nama_lengkap }}" class="h-full w-full object-cover transition duration-300 group-hover:scale-105">
                            <span class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/70 to-transparent px-4 pb-3 pt-8 text-xs font-semibold text-white opacity-0 transition group-hover:opacity-100 group-focus-visible:opacity-100">Lihat foto ukuran penuh</span>
                        </a>
                    @else
                        <div class="flex h-56 items-center justify-center bg-red-50 text-5xl font-black text-[#D71920]">{{ strtoupper(substr($pengurus->nama_lengkap, 0, 1)) }}</div>
                    @endif
                    <div class="p-5">
                        <h2 class="font-black text-slate-900">{{ $pengurus->nama_lengkap }}</h2>
                        <p class="website-page-accent mt-1 text-sm font-bold">{{ $pengurus->jabatan }}</p>
                        @if($pengurus->bidang)<p class="mt-4 text-sm text-slate-600">{{ $pengurus->bidang }}</p>@endif
                        @if($pengurus->periode_mulai || $pengurus->periode_selesai)<p class="mt-3 border-t border-slate-100 pt-3 text-xs text-slate-500">Periode {{ $pengurus->periode_mulai ?: '?' }}–{{ $pengurus->periode_selesai ?: '?' }}</p>@endif
                    </div>
                </article>
            @empty
                <div class="col-span-full rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-14 text-center"><h2 class="font-bold text-slate-800">Data pengurus belum tersedia</h2><p class="mt-2 text-sm text-slate-500">Susunan pengurus akan ditampilkan setelah data ditambahkan oleh Admin KONI.</p></div>
            @endforelse
        </div>
    </section>
@endif
@endsection
