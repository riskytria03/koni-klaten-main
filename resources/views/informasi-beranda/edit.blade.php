@extends($layout)

@section('title', 'Edit Informasi Beranda')
@section('heading', 'Edit Informasi Beranda')

@section('content')
<div class="mx-auto max-w-4xl rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8">
    <div class="mb-6">
        <h2 class="text-xl font-black">{{ $typeLabels[$item->jenis] }}</h2>
        <p class="mt-1 text-sm text-slate-500">Perbarui isi atau status publikasi informasi ini.</p>
    </div>
    @include('informasi-beranda._form')
</div>
@endsection
