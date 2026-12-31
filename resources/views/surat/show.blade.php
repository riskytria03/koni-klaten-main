@extends($layout)

@section('title', 'Detail Surat')
@section('heading', 'Detail Surat')

@section('content')
@php
    $routeBase = $prefix === 'admin' ? 'admin.persuratan' : $prefix.'.surat';
    $statusLabels = \App\Models\Surat::statusLabels();
    $isCreator = (int) $surat->created_by === (int) auth()->id();
    $canEdit = $isCreator && in_array($surat->status, [\App\Models\Surat::STATUS_DRAFT, \App\Models\Surat::STATUS_REVISI], true);
    $canSubmit = $canEdit;
    $canStaffReview = $prefix === 'staff' && ! $isCreator && in_array($surat->status, [\App\Models\Surat::STATUS_DIAJUKAN, \App\Models\Surat::STATUS_PERLU_REVISI_STAFF], true);
    $canStaffForward = $prefix === 'staff' && $surat->status === \App\Models\Surat::STATUS_DIAJUKAN;
    $canStaffDeliver = $prefix === 'staff' && ! $isCreator && $surat->status === \App\Models\Surat::STATUS_MENUNGGU_PENYAMPAIAN;
    $canAdminDecide = auth()->user()->hasAnyRole(['ketua_koni', 'sekretaris_koni'])
        && in_array($prefix, ['admin', 'sekretaris'], true)
        && $surat->status === \App\Models\Surat::STATUS_DITERUSKAN;
    $decisionHeading = auth()->user()->hasRole('sekretaris_koni') ? 'Keputusan Sekretaris KONI' : 'Keputusan Ketua KONI';
    $canStaffSendDisposition = $prefix === 'staff' && in_array($surat->status, [
        \App\Models\Surat::STATUS_REVISI,
        \App\Models\Surat::STATUS_DITERIMA,
        \App\Models\Surat::STATUS_DITOLAK,
    ], true);
    $canCaborReply = $prefix === 'cabor' && in_array($surat->status, [
        \App\Models\Surat::STATUS_REVISI,
        \App\Models\Surat::STATUS_DITERIMA,
        \App\Models\Surat::STATUS_DITOLAK,
    ], true);
    $canLeadershipReply = auth()->user()->hasAnyRole(['admin_koni', 'ketua_koni', 'sekretaris_koni'])
        && in_array($prefix, ['admin', 'sekretaris'], true);
    $leadershipReplyRole = auth()->user()->hasRole('admin_koni')
        ? 'Admin Master'
        : (auth()->user()->hasRole('ketua_koni') ? 'Ketua KONI' : 'Sekretaris KONI');
    $canCreateReply = auth()->user()->hasAnyRole(['admin_koni', 'ketua_koni', 'sekretaris_koni', 'staff_koni', 'admin_cabor', 'pengurus'])
        && $surat->jenis_surat !== 'balasan';
    $decisionRoute = $routeBase.'.keputusan';
    $decisionRoleLabel = match ($surat->decision_by_role) {
        'ketua_koni' => 'Ketua KONI',
        'sekretaris_koni' => 'Sekretaris KONI',
        null => 'Belum ada keputusan',
        default => 'Pimpinan KONI',
    };
    $statusColor = match ($surat->status) {
        'diterima' => 'bg-green-100 text-green-800',
        'ditolak' => 'bg-red-100 text-red-800',
        'revisi', 'perlu_revisi_staff' => 'bg-amber-100 text-amber-800',
        'diteruskan_admin', 'menunggu_penyampaian' => 'bg-blue-100 text-blue-800',
        default => 'bg-gray-100 text-gray-700',
    };
@endphp

<div class="space-y-6">
    @if (session('success'))
        <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-semibold text-green-800">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <p class="font-bold">Periksa kembali data yang dimasukkan:</p>
            <ul class="mt-2 list-disc space-y-1 pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route($routeBase.'.index') }}" class="text-sm font-bold text-gray-600 hover:text-red-600">← Kembali ke daftar surat</a>
        <span class="inline-flex rounded-full px-3 py-1.5 text-xs font-black {{ $statusColor }}">{{ $statusLabels[$surat->status] ?? $surat->status }}</span>
    </div>

    <section class="grid gap-6 xl:grid-cols-[minmax(0,1.5fr)_minmax(300px,1fr)]">
        <div class="space-y-6">
            <article class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm sm:p-8">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-[0.18em] text-red-600">{{ \App\Models\Surat::jenisSuratLabels()[$surat->jenis_surat] ?? ucfirst($surat->jenis_surat) }}</p>
                        <h2 class="mt-2 text-2xl font-black text-gray-900">{{ $surat->perihal }}</h2>
                        <p class="mt-2 text-sm text-gray-500">{{ $surat->cabangOlahraga?->nama ?? 'KONI Kabupaten Klaten' }}</p>
                    </div>
                    <div class="rounded-xl bg-gray-50 px-4 py-3 text-right">
                        <p class="text-xs text-gray-500">Tanggal surat</p>
                        <p class="mt-1 font-bold text-gray-900">{{ $surat->tanggal_surat?->format('d M Y') }}</p>
                    </div>
                </div>

                <dl class="mt-7 grid gap-4 border-t border-gray-100 pt-6 sm:grid-cols-2">
                    <div><dt class="text-xs font-semibold text-gray-500">Nomor surat</dt><dd class="mt-1 text-sm font-bold text-gray-900">{{ $surat->nomor_surat ?: 'Belum dicantumkan' }}</dd></div>
                    <div><dt class="text-xs font-semibold text-gray-500">Diajukan oleh</dt><dd class="mt-1 text-sm font-bold text-gray-900">{{ $surat->creator?->name ?? 'Pengguna tidak tersedia' }}</dd></div>
                    <div><dt class="text-xs font-semibold text-gray-500">Diperiksa Staff</dt><dd class="mt-1 text-sm font-bold text-gray-900">{{ $surat->staff?->name ?? 'Belum diperiksa' }}</dd></div>
                    <div><dt class="text-xs font-semibold text-gray-500">Pemberi keputusan</dt><dd class="mt-1 text-sm font-bold text-gray-900">{{ $prefix === 'cabor' && $surat->status === 'menunggu_penyampaian' ? 'Belum disampaikan' : ($surat->decisionMaker?->name ? $surat->decisionMaker->name.' · '.$decisionRoleLabel : (in_array($surat->status, ['perlu_revisi_staff', 'menunggu_penyampaian', 'revisi', 'diterima', 'ditolak'], true) && $surat->keputusan_admin ? ucfirst($surat->keputusan_admin) : 'Belum ada keputusan')) }}</dd></div>
                </dl>

                @if ($surat->replyTo)
                    <p class="mt-4 rounded-lg bg-blue-50 p-3 text-sm text-blue-900">Surat balasan untuk <a class="font-bold underline" href="{{ route($routeBase.'.show', $surat->replyTo) }}">{{ $surat->replyTo->perihal }}</a></p>
                @endif

                @if ($surat->ringkasan)
                    <div class="mt-7 border-t border-gray-100 pt-6">
                        <h3 class="text-sm font-black text-gray-900">Ringkasan / Keterangan</h3>
                        <p class="mt-2 whitespace-pre-line text-sm leading-7 text-gray-600">{{ $surat->ringkasan }}</p>
                    </div>
                @endif

                @if ($safeBodyHtml !== '')
                    <div class="mt-7 border-t border-gray-100 pt-6">
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                            <h3 class="text-sm font-black text-gray-900">Isi Surat</h3>
                            <a href="{{ route($routeBase.'.print', $surat) }}" target="_blank" rel="noopener" class="rounded-lg border border-gray-300 px-3 py-2 text-xs font-bold text-gray-700 hover:border-red-300 hover:text-red-700">Pratinjau / Cetak / Simpan PDF</a>
                        </div>
                        <article class="prose max-w-none rounded-xl border border-gray-200 bg-white p-5 text-sm leading-7 text-gray-700">{!! $safeBodyHtml !!}</article>
                    </div>
                @endif

                <div class="mt-7 border-t border-gray-100 pt-6">
                    <h3 class="text-sm font-black text-gray-900">Dokumen</h3>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @if ($surat->file_path)
                            @include('surat._file-actions', ['label' => 'Surat asli', 'name' => $surat->file_original_name ?: basename($surat->file_path), 'jenis' => 'asli', 'messageId' => null, 'downloadUrl' => route($routeBase.'.file', [$surat, 'asli'])])
                        @endif
                        @if ($surat->staff_attachment_path && ($prefix !== 'cabor' || in_array($surat->status, ['revisi', 'diterima', 'ditolak'], true)))
                            @include('surat._file-actions', ['label' => 'Lampiran Staff', 'name' => $surat->staff_attachment_original_name ?: basename($surat->staff_attachment_path), 'jenis' => 'staff', 'messageId' => null, 'downloadUrl' => route($routeBase.'.file', [$surat, 'staff'])])
                        @endif
                        @if ($surat->admin_response_path && ($prefix !== 'cabor' || in_array($surat->status, ['revisi', 'diterima', 'ditolak'], true)))
                            @include('surat._file-actions', ['label' => 'Dokumen balasan pimpinan', 'name' => $surat->admin_response_original_name ?: basename($surat->admin_response_path), 'jenis' => 'balasan', 'messageId' => null, 'downloadUrl' => route($routeBase.'.file', [$surat, 'balasan'])])
                        @endif
                    </div>
                </div>

                @if ($relatedReplies->isNotEmpty())
                    <div class="mt-6 border-t border-gray-100 pt-6">
                        <h3 class="text-sm font-black text-gray-900">Surat Balasan Terkait</h3>
                        <ul class="mt-3 space-y-2">
                            @foreach ($relatedReplies as $reply)
                                <li><a class="text-sm font-semibold text-red-700 hover:underline" href="{{ route($routeBase.'.show', $reply) }}">{{ $reply->perihal }} · {{ \App\Models\Surat::statusLabels()[$reply->status] ?? $reply->status }}</a></li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </article>

            <article class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
                <h3 class="text-lg font-black text-gray-900">Riwayat Proses Surat</h3>
                <p class="mt-1 text-sm text-gray-500">Setiap perubahan status dicatat untuk menjaga jejak administrasi.</p>
                <ol class="mt-6 space-y-5">
                    @forelse ($activities as $activity)
                        <li class="relative border-l-2 border-gray-200 pb-1 pl-5 last:border-transparent">
                            <span class="absolute -left-[7px] top-1 h-3 w-3 rounded-full bg-red-600 ring-4 ring-white"></span>
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm font-black text-gray-900">{{ $activity->action === 'keputusan_admin' ? 'Keputusan Ketua / Sekretaris KONI' : str($activity->action)->replace('_', ' ')->title() }}</p>
                                <time class="text-xs text-gray-500">{{ $activity->created_at?->format('d M Y, H:i') }}</time>
                            </div>
                            <p class="mt-1 text-xs text-gray-500">{{ $activity->actor?->name ?? 'Sistem' }}@if($activity->status_to) · {{ $statusLabels[$activity->status_to] ?? $activity->status_to }}@endif</p>
                            @if ($activity->catatan)
                                <p class="mt-2 whitespace-pre-line rounded-lg bg-gray-50 p-3 text-sm leading-6 text-gray-600">{{ $activity->catatan }}</p>
                            @endif
                        </li>
                    @empty
                        <li class="text-sm text-gray-500">Belum ada riwayat aktivitas.</li>
                    @endforelse
                </ol>
            </article>

            <article class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="text-lg font-black text-gray-900">Pesan dan Disposisi</h3>
                        <p class="mt-1 text-sm text-gray-500">Catatan Staff dan balasan Admin Cabor tersimpan dalam riwayat surat ini.</p>
                    </div>
                    <span class="rounded-full bg-gray-100 px-3 py-1 text-xs font-bold text-gray-600">{{ $surat->messages->count() }} pesan</span>
                </div>

                <div class="mt-5 space-y-4">
                    @forelse ($surat->messages as $message)
                        @php
                            $isStaffMessage = $message->sender_role === 'staff_koni';
                            $messageTone = $isStaffMessage ? 'border-blue-200 bg-blue-50/70' : 'border-emerald-200 bg-emerald-50/70';
                        @endphp
                        <div class="rounded-xl border {{ $messageTone }} p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <p class="text-sm font-black text-gray-900">{{ $message->sender?->name ?? 'Pengguna tidak tersedia' }}</p>
                                    <p class="mt-0.5 text-xs font-semibold text-gray-500">{{ $message->senderRoleLabel() }} · {{ $message->typeLabel() }}</p>
                                </div>
                                <time class="text-xs text-gray-500">{{ $message->created_at?->timezone(config('app.timezone'))->format('d M Y, H:i') }}</time>
                            </div>
                            @if ($message->body)
                                <p class="mt-3 whitespace-pre-line text-sm leading-6 text-gray-700">{{ $message->body }}</p>
                            @endif
                            @if ($message->attachment_path)
                                <div class="mt-3">
                                    @include('surat._file-actions', ['label' => 'Lampiran pesan', 'name' => $message->attachment_original_name ?: basename($message->attachment_path), 'jenis' => 'pesan', 'messageId' => $message->id, 'downloadUrl' => route($routeBase.'.pesan.file', [$surat, $message])])
                                </div>
                            @endif
                            @if ((int) $message->sender_id === (int) auth()->id())
                                <p class="mt-2 text-right text-[11px] font-bold {{ $message->read_at ? 'text-blue-600' : 'text-gray-500' }}">
                                    @if($message->read_at)
                                        ✓✓ Dibaca {{ $message->read_at->timezone(config('app.timezone'))->format('H:i') }}
                                    @else
                                        ✓ Terkirim
                                    @endif
                                    @if($message->edited_at)
                                        · diedit
                                    @endif
                                </p>
                                @if($message->body)
                                    <details class="mt-2">
                                        <summary class="cursor-pointer text-xs font-bold text-gray-600">Edit pesan</summary>
                                        <form method="POST" action="{{ route('surat.pesan.update', $message) }}" class="mt-2 space-y-2">
                                            @csrf
                                            @method('PUT')
                                            <textarea name="body" rows="3" maxlength="3000" required class="w-full rounded-lg border-gray-300 text-sm">{{ $message->body }}</textarea>
                                            <button class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-bold text-gray-700">Simpan edit</button>
                                        </form>
                                    </details>
                                @endif
                                <form method="POST" action="{{ route('surat.pesan.destroy', $message) }}" class="mt-2 text-right" onsubmit="return confirm('Hapus pesan persuratan ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="text-xs font-bold text-red-700">Hapus pesan</button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <p class="rounded-xl border border-dashed border-gray-300 px-4 py-8 text-center text-sm text-gray-500">Belum ada pesan disposisi atau balasan untuk surat ini.</p>
                    @endforelse
                </div>

                @if ($canStaffSendDisposition)
                    <form method="POST" action="{{ route('staff.surat.pesan.store', $surat) }}" enctype="multipart/form-data" class="mt-5 space-y-3 border-t border-gray-100 pt-5">
                        @csrf
                        <h4 class="font-black text-gray-900">Kirim pesan lanjutan ke pembuat surat</h4>
                        <fieldset>
                            <legend class="block text-sm font-bold text-gray-700">Tujuan Admin (opsional)</legend>
                            <p class="mt-1 text-xs text-gray-500">Kosongkan untuk mengirim kepada pembuat surat seperti biasa. Pilih satu atau beberapa admin untuk tujuan khusus.</p>
                            <div class="mt-2 grid max-h-48 gap-2 overflow-y-auto sm:grid-cols-2">
                                @forelse($letterAdminRecipients as $recipient)
                                    <label class="rounded-lg border border-gray-200 px-3 py-2 text-sm text-gray-700">
                                        <input type="checkbox" name="recipient_ids[]" value="{{ $recipient->id }}">
                                        {{ $recipient->name }} · {{ $recipient->cabangOlahraga?->nama ?? 'KONI' }}
                                    </label>
                                @empty
                                    <p class="text-sm text-gray-500">Tidak ada admin aktif sebagai penerima.</p>
                                @endforelse
                            </div>
                        </fieldset>
                        <label for="staff_message_body" class="block text-sm font-bold text-gray-700">Isi disposisi / pesan</label>
                        <textarea id="staff_message_body" name="body" rows="3" maxlength="3000" required class="w-full rounded-lg border-gray-300 text-sm" placeholder="Tuliskan arahan atau keterangan untuk pembuat surat"></textarea>
                        <label for="staff_message_attachment" class="block text-sm font-bold text-gray-700">Lampiran (opsional)</label>
                        <input id="staff_message_attachment" type="file" name="attachment" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" class="w-full rounded-lg border border-gray-300 p-2 text-xs">
                        <button class="w-full rounded-lg bg-[#E60012] px-4 py-3 text-sm font-bold text-white hover:bg-red-700">Kirim Disposisi</button>
                    </form>
                @endif

                @if ($canCaborReply)
                    <form method="POST" action="{{ route('cabor.surat.pesan.store', $surat) }}" enctype="multipart/form-data" class="mt-5 space-y-3 border-t border-gray-100 pt-5">
                        @csrf
                        <h4 class="font-black text-gray-900">Balas pesan Staff KONI</h4>
                        <fieldset>
                            <legend class="block text-sm font-bold text-gray-700">Tujuan penerima</legend>
                            @if(auth()->user()->hasRole('pengurus'))
                                <p class="mt-1 text-xs text-gray-500">Pengurus dapat memilih satu atau beberapa penerima dari semua akun aktif.</p>
                            @else
                                <p class="mt-1 text-xs text-gray-500">Pesan Admin Cabor akan dikirim ke Staff KONI.</p>
                            @endif
                            @if(auth()->user()->hasRole('pengurus'))
                                <div class="mt-2 grid max-h-48 gap-2 overflow-y-auto sm:grid-cols-2">
                                    @forelse($letterAdminRecipients as $recipient)
                                        <label class="rounded-lg border border-gray-200 px-3 py-2 text-sm text-gray-700">
                                            <input type="checkbox" name="recipient_ids[]" value="{{ $recipient->id }}">
                                            {{ $recipient->name }} · {{ $recipient->cabangOlahraga?->nama ?? 'KONI' }}
                                        </label>
                                    @empty
                                        <p class="text-sm text-gray-500">Tidak ada akun aktif sebagai penerima.</p>
                                    @endforelse
                                </div>
                            @endif
                        </fieldset>
                        <label for="cabor_message_body" class="block text-sm font-bold text-gray-700">Komentar / keterangan balasan</label>
                        <textarea id="cabor_message_body" name="body" rows="3" maxlength="3000" class="w-full rounded-lg border-gray-300 text-sm" placeholder="Tulis komentar atau keterangan balasan surat"></textarea>
                        <label for="cabor_message_attachment" class="block text-sm font-bold text-gray-700">Unggah surat balasan (opsional jika komentar diisi)</label>
                        <input id="cabor_message_attachment" type="file" name="attachment" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" class="w-full rounded-lg border border-gray-300 p-2 text-xs">
                        <p class="text-xs text-gray-500">Isi komentar atau unggah dokumen. Salah satu wajib diisi. Maksimal 10 MB.</p>
                        <button class="w-full rounded-lg bg-[#E60012] px-4 py-3 text-sm font-bold text-white hover:bg-red-700">Kirim Balasan ke Staff KONI</button>
                    </form>
                @endif

                @if ($canLeadershipReply)
                    <form method="POST" action="{{ route($routeBase.'.pesan.store', $surat) }}" enctype="multipart/form-data" class="mt-5 space-y-3 border-t border-gray-100 pt-5">
                        @csrf
                        <h4 class="font-black text-gray-900">Balas percakapan sebagai {{ $leadershipReplyRole }}</h4>
                        <fieldset>
                            <legend class="block text-sm font-bold text-gray-700">Tujuan penerima</legend>
                            <p class="mt-1 text-xs text-gray-500">Pilih satu atau beberapa akun penerima. Kosongkan untuk menggunakan penerima umum surat.</p>
                            <div class="mt-2 grid max-h-48 gap-2 overflow-y-auto sm:grid-cols-2">
                                @forelse($letterAdminRecipients as $recipient)
                                    <label class="rounded-lg border border-gray-200 px-3 py-2 text-sm text-gray-700">
                                        <input type="checkbox" name="recipient_ids[]" value="{{ $recipient->id }}">
                                        {{ $recipient->name }} · {{ $recipient->cabangOlahraga?->nama ?? 'KONI' }}
                                    </label>
                                @empty
                                    <p class="text-sm text-gray-500">Tidak ada akun aktif sebagai penerima.</p>
                                @endforelse
                            </div>
                        </fieldset>
                        <label for="leadership_message_body" class="block text-sm font-bold text-gray-700">Komentar / arahan</label>
                        <textarea id="leadership_message_body" name="body" rows="3" maxlength="3000" class="w-full rounded-lg border-gray-300 text-sm" placeholder="Tulis balasan atau arahan terkait surat ini"></textarea>
                        <label for="leadership_message_attachment" class="block text-sm font-bold text-gray-700">Lampiran (opsional)</label>
                        <input id="leadership_message_attachment" type="file" name="attachment" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" class="w-full rounded-lg border border-gray-300 p-2 text-xs">
                        <p class="text-xs text-gray-500">Isi komentar atau unggah dokumen. Salah satu wajib diisi. Maksimal 10 MB. Balasan tidak mengubah keputusan maupun status surat.</p>
                        <button class="w-full rounded-lg bg-[#E60012] px-4 py-3 text-sm font-bold text-white hover:bg-red-700">Kirim Balasan</button>
                    </form>
                @endif
            </article>
        </div>

        <aside class="space-y-6">
            @if ($prefix === 'cabor' && $surat->status === \App\Models\Surat::STATUS_MENUNGGU_PENYAMPAIAN)
                <div class="rounded-xl border border-blue-200 bg-blue-50 p-5 text-sm leading-6 text-blue-900">Keputusan Ketua atau Sekretaris KONI sudah diproses. Staff KONI sedang menyampaikan hasil resmi kepada Admin Cabor.</div>
            @endif

            @if ($prefix === 'staff' && $surat->status === \App\Models\Surat::STATUS_PERLU_REVISI_STAFF)
                <div class="rounded-xl border border-amber-200 bg-amber-50 p-5">
                    <h3 class="font-black text-amber-900">Keputusan Ketua / Sekretaris KONI meminta revisi</h3>
                    <p class="mt-2 whitespace-pre-line text-sm leading-6 text-amber-800">{{ $surat->catatan_admin }}</p>
                    <p class="mt-2 text-xs text-amber-700">Staff perlu meneruskan catatan ini kepada Admin Cabor.</p>
                </div>
            @endif

            @if ($prefix === 'staff' && $surat->status === \App\Models\Surat::STATUS_MENUNGGU_PENYAMPAIAN)
                <div class="rounded-xl border border-blue-200 bg-blue-50 p-5">
                    <h3 class="font-black text-blue-900">Keputusan Ketua / Sekretaris KONI</h3>
                    <p class="mt-2 text-sm font-bold text-blue-900">{{ ucfirst($surat->keputusan_admin ?? '-') }}</p>
                    @if ($surat->catatan_admin)<p class="mt-2 whitespace-pre-line text-sm text-blue-800">{{ $surat->catatan_admin }}</p>@endif
                    <p class="mt-3 text-xs text-blue-700">Sampaikan hasil ini kepada Admin Cabor untuk menutup proses surat.</p>
                </div>
            @endif

            @if ($canEdit)
                <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <h3 class="font-black text-gray-900">Tindakan Pembuat Surat</h3>
                    @if ($surat->status === \App\Models\Surat::STATUS_REVISI && $surat->catatan_staff)
                        <div class="mt-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                            <p class="font-bold">Catatan revisi Staff</p>
                            <p class="mt-1 whitespace-pre-line">{{ $surat->catatan_staff }}</p>
                        </div>
                    @endif
                    <div class="mt-4 flex flex-wrap items-center gap-2">
                        <form method="POST" action="{{ route($routeBase.'.submit', $surat) }}">@csrf<button class="rounded-md bg-[#E60012] px-3 py-1.5 text-xs font-bold text-white hover:bg-red-700">Kirim Langsung ke Staff</button></form>
                        <a href="{{ route($routeBase.'.edit', $surat) }}" class="rounded-md bg-gray-900 px-3 py-1.5 text-xs font-bold text-white">Edit Surat</a>
                        @if ($surat->status === \App\Models\Surat::STATUS_DRAFT)
                            <form method="POST" action="{{ route($routeBase.'.destroy', $surat) }}" onsubmit="return confirm('Hapus draft surat ini?')">@csrf @method('DELETE')<button class="rounded-md border border-red-200 px-3 py-1.5 text-xs font-bold text-red-700">Hapus Draft</button></form>
                        @endif
                    </div>
                </section>
            @endif

            @if ($canCreateReply)
                <a href="{{ route($routeBase.'.reply.create', $surat) }}" class="block rounded-xl bg-[#E60012] px-4 py-3 text-center text-sm font-bold text-white hover:bg-red-700">Buat Surat Balasan Tertaut</a>
            @endif

            @if ($prefix === 'staff' && $isCreator && $surat->status !== \App\Models\Surat::STATUS_DRAFT)
                <div class="rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900">Surat ini Anda buat. Agar pemeriksaan tetap independen, surat ini tidak dapat Anda teruskan atau setujui sendiri.</div>
            @endif

            @if ($canStaffReview)
                <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                    <h3 class="font-black text-gray-900">Tindakan Staff KONI</h3>
                    @if ($canStaffForward)
                        <form method="POST" action="{{ route('staff.surat.teruskan', $surat) }}" enctype="multipart/form-data" class="mt-4 space-y-3">
                            @csrf
                            <label class="block text-sm font-bold text-gray-700" for="catatan_staff_forward">Catatan pengantar untuk pimpinan KONI</label>
                            <textarea id="catatan_staff_forward" name="catatan_staff" rows="3" maxlength="3000" class="w-full rounded-lg border-gray-300 text-sm" placeholder="Catatan pemeriksaan atau pengantar (opsional)"></textarea>
                            <label class="block text-sm font-bold text-gray-700" for="lampiran_staff">Lampiran Staff (opsional)</label>
                            <input id="lampiran_staff" type="file" name="lampiran_staff" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" class="w-full rounded-lg border border-gray-300 p-2 text-xs">
                            <button class="w-full rounded-lg bg-[#E60012] px-4 py-3 text-sm font-bold text-white hover:bg-red-700">Teruskan ke pimpinan KONI</button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('staff.surat.revisi', $surat) }}" class="mt-5 space-y-3 border-t border-gray-100 pt-5">
                        @csrf
                        <label for="catatan_staff_revisi" class="block text-sm font-bold text-gray-700">{{ $surat->status === \App\Models\Surat::STATUS_PERLU_REVISI_STAFF ? 'Catatan revisi dari Ketua / Sekretaris KONI' : 'Catatan revisi untuk Admin Cabor' }}</label>
                        <textarea id="catatan_staff_revisi" name="catatan_staff" rows="3" maxlength="3000" required class="w-full rounded-lg border-gray-300 text-sm" placeholder="Jelaskan bagian yang perlu diperbaiki">{{ old('catatan_staff', $surat->status === \App\Models\Surat::STATUS_PERLU_REVISI_STAFF ? $surat->catatan_admin : '') }}</textarea>
                        <button class="w-full rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm font-bold text-amber-900">{{ $surat->status === \App\Models\Surat::STATUS_PERLU_REVISI_STAFF ? 'Kirim Catatan Revisi ke Admin Cabor' : 'Minta Revisi Admin Cabor' }}</button>
                    </form>
                </section>
            @endif

            @if ($canAdminDecide)
                <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                    <h3 class="font-black text-gray-900">{{ $decisionHeading }}</h3>
                    <p class="mt-1 text-xs leading-5 text-gray-500">Ketua atau Sekretaris KONI dapat memberikan satu keputusan. Sistem mencatat nama dan jabatan pemberi keputusan. Admin KONI berperan sebagai master administrator.</p>
                    <form method="POST" action="{{ route($decisionRoute, $surat) }}" enctype="multipart/form-data" class="mt-4 space-y-3">
                        @csrf
                        <label for="keputusan_admin" class="block text-sm font-bold text-gray-700">Keputusan</label>
                        <select id="keputusan_admin" name="keputusan_admin" required class="w-full rounded-lg border-gray-300 text-sm">
                            <option value="">Pilih keputusan</option>
                            <option value="diterima">Disetujui / Diterima</option>
                            <option value="ditolak">Ditolak</option>
                            <option value="revisi">Perlu Revisi</option>
                        </select>
                        <label for="catatan_admin" class="block text-sm font-bold text-gray-700">Catatan keputusan <span class="font-normal text-gray-500">(wajib untuk ditolak/revisi)</span></label>
                        <textarea id="catatan_admin" name="catatan_admin" rows="4" maxlength="3000" class="w-full rounded-lg border-gray-300 text-sm" placeholder="Alasan atau arahan keputusan"></textarea>
                        <label for="file_balasan" class="block text-sm font-bold text-gray-700">Dokumen balasan (opsional)</label>
                        <input id="file_balasan" type="file" name="file_balasan" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" class="w-full rounded-lg border border-gray-300 p-2 text-xs">
                        <button class="w-full rounded-lg bg-[#E60012] px-4 py-3 text-sm font-bold text-white hover:bg-red-700">Simpan Keputusan</button>
                    </form>
                </section>
            @endif

            @if ($canStaffDeliver)
                <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                    <h3 class="font-black text-gray-900">Sampaikan Hasil ke Pembuat Surat</h3>
                    <p class="mt-2 text-sm text-gray-600">Staff meneruskan keputusan dan disposisi ini kepada pembuat surat. Pembuat surat dapat memberikan tindak lanjut atau membuat surat balasan tertaut.</p>
                    <form method="POST" action="{{ route('staff.surat.sampaikan', $surat) }}" enctype="multipart/form-data" class="mt-4 space-y-3" onsubmit="return confirm('Teruskan hasil keputusan dan disposisi ini kepada Admin Cabor?')">
                        @csrf
                        <fieldset>
                            <legend class="block text-sm font-bold text-gray-700">Tujuan Admin (opsional)</legend>
                            <p class="mt-1 text-xs text-gray-500">Kosongkan untuk menyampaikan kepada pembuat surat seperti biasa.</p>
                            <div class="mt-2 grid max-h-48 gap-2 overflow-y-auto">
                                @forelse($letterAdminRecipients as $recipient)
                                    <label class="rounded-lg border border-gray-200 px-3 py-2 text-sm text-gray-700">
                                        <input type="checkbox" name="recipient_ids[]" value="{{ $recipient->id }}">
                                        {{ $recipient->name }} · {{ $recipient->cabangOlahraga?->nama ?? 'KONI' }}
                                    </label>
                                @empty
                                    <p class="text-sm text-gray-500">Tidak ada admin aktif sebagai penerima.</p>
                                @endforelse
                            </div>
                        </fieldset>
                        <label for="catatan_disposisi" class="block text-sm font-bold text-gray-700">Catatan disposisi untuk pembuat surat (opsional)</label>
                        <textarea id="catatan_disposisi" name="catatan_disposisi" rows="3" maxlength="3000" class="w-full rounded-lg border-gray-300 text-sm" placeholder="Tambahkan arahan atau keterangan penyampaian hasil"></textarea>
                        <label for="lampiran_disposisi" class="block text-sm font-bold text-gray-700">Lampiran disposisi (opsional)</label>
                        <input id="lampiran_disposisi" type="file" name="lampiran_disposisi" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" class="w-full rounded-lg border border-gray-300 p-2 text-xs">
                        <button class="w-full rounded-lg bg-[#E60012] px-4 py-3 text-sm font-bold text-white hover:bg-red-700">Teruskan Disposisi ke Pembuat Surat</button>
                    </form>
                </section>
            @endif

            <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <h3 class="font-black text-gray-900">Informasi Alur</h3>
                <ol class="mt-3 space-y-2 text-xs leading-5 text-gray-600">
                    <li>1. Admin Cabor mengajukan surat kepada Staff KONI.</li>
                    <li>2. Staff memeriksa dan meneruskan surat kepada pimpinan KONI, atau meminta revisi.</li>
                    <li>3. Ketua atau Sekretaris KONI memberikan keputusan. Sistem mencatat siapa yang menyetujui, menolak, atau meminta revisi.</li>
                    <li>4. Staff menyampaikan keputusan kepada Admin Cabor dan menutup proses.</li>
                </ol>
            </section>
        </aside>
    </section>
</div>
@endsection
