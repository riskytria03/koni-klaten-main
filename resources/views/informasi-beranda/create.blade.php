@extends($layout)

@section('title', 'Tambah '.$typeLabels[$item->jenis])
@section('heading', 'Tambah Informasi Beranda')

@section('content')
<div class="mx-auto max-w-4xl rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8">
    <div class="mb-6">
        <h2 class="text-xl font-black">{{ $typeLabels[$item->jenis] }}</h2>
        <p class="mt-1 text-sm text-slate-500">Informasi yang dipublikasikan akan langsung tampil di beranda publik KONI.</p>
    </div>
    @include('informasi-beranda._form')
</div>
@endsection
