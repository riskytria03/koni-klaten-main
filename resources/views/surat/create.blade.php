@extends($layout)
@section('title', $replyTo ? 'Buat Surat Balasan' : 'Buat Surat')
@section('heading', $replyTo ? 'Buat Surat Balasan' : 'Buat Surat Baru')
@section('content')
<div class="mx-auto max-w-4xl rounded-2xl border border-gray-200 bg-white p-6 shadow-sm sm:p-8">
    <div class="mb-6">
        <h2 class="text-xl font-black">{{ $replyTo ? 'Editor Surat Balasan' : 'Editor Surat KONI' }}</h2>
        <p class="mt-2 text-sm leading-relaxed text-gray-500">Tulis dan format surat langsung di website. Anda dapat menyimpan sebagai draft atau mengajukannya langsung ke Staff KONI untuk diperiksa sebelum keputusan Ketua/Sekretaris.</p>
    </div>
    <form method="POST" action="{{ $replyTo ? route($routeBase.'.reply.store', $replyTo) : route($routeBase.'.store') }}" enctype="multipart/form-data">
        @include('surat._form')
    </form>
</div>
@endsection
