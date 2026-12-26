<div class="mb-4">
    <a
        href="{{ route('public.home') }}"
        onclick="if (window.history.length > 1) { event.preventDefault(); window.history.back(); }"
        class="back-to-previous inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-bold text-gray-700 shadow-sm transition hover:border-red-500 hover:bg-red-50 hover:text-red-600"
        aria-label="Kembali ke halaman sebelumnya"
    >
        <span aria-hidden="true">←</span>
        <span>Kembali</span>
    </a>
</div>
