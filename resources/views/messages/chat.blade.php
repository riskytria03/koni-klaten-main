@extends($layout)

@section('title', 'Chat Pribadi')
@section('heading', 'Chat Pribadi')

@section('content')
@php
    $oldCaborIds = is_array(old('cabor_ids')) ? old('cabor_ids') : [];
    $oldUserIds = is_array(old('user_ids')) ? old('user_ids') : [];
    $oldAdminIds = is_array(old('admin_ids')) ? old('admin_ids') : [];
@endphp
<div class="mx-auto max-w-6xl space-y-6">
    @if($isAdminMaster)
        <section class="rounded-2xl border border-amber-200 bg-amber-50 p-4 shadow-sm sm:p-5">
            <form method="POST" action="{{ route('chat.mode-athlete-coach') }}" class="flex flex-wrap items-center justify-between gap-4">
                @csrf
                <div>
                    <h3 class="font-black text-gray-900">Mode Chat Atlet dan Pelatih</h3>
                    <p class="mt-1 text-sm text-gray-600">
                        @if($athleteCoachChatEnabled)
                            Mode aktif: Atlet dan Pelatih dapat membuka chat dan mengirim pesan ke semua akun.
                        @else
                            Mode nonaktif: Atlet dan Pelatih belum dapat membuka Chat Pribadi.
                        @endif
                    </p>
                </div>
                <input type="hidden" name="enabled" value="{{ $athleteCoachChatEnabled ? '0' : '1' }}">
                <button class="rounded-lg {{ $athleteCoachChatEnabled ? 'bg-gray-800' : 'bg-red-600' }} px-4 py-2.5 text-sm font-bold text-white">
                    {{ $athleteCoachChatEnabled ? 'Nonaktifkan Mode' : 'Aktifkan Mode' }}
                </button>
            </form>
        </section>
    @endif
    <section class="rounded-2xl bg-gradient-to-r from-[#171717] to-[#43151b] p-6 text-white">
        <h2 class="text-2xl font-black">Chat Pribadi</h2>
        <p class="mt-2 text-sm text-white/80">Kirim pesan atau dokumen kepada pengguna yang dipilih. Pesan persuratan resmi tetap tersedia secara terpisah.</p>
        <a href="{{ route('messages.index') }}" class="mt-4 inline-flex rounded-lg bg-white px-4 py-2 text-sm font-bold text-gray-900">Pesan Persuratan</a>
    </section>

    @if(session('success'))
        <div role="status" class="rounded-xl border border-green-200 bg-green-50 p-4 text-sm font-semibold text-green-800">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div role="alert" class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            <p class="font-bold">Pesan belum dapat dikirim:</p>
            <ul class="mt-2 list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="grid gap-4 lg:grid-cols-[minmax(14rem,1fr)_2fr]">
        <section class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
            <h3 class="font-black">Pilih penerima</h3>
            <p class="mt-1 text-xs text-gray-500">Pilih akun untuk memulai atau melanjutkan percakapan pribadi.</p>
            <label for="contact-search" class="mt-3 block text-xs font-bold text-gray-700">Cari nama atau username</label>
            <input id="contact-search" type="search" autocomplete="off" placeholder="Contoh: admin_renang" class="mt-1 w-full rounded-lg border-gray-300 text-sm" data-chat-recipient-search="contact-search">
            <p class="mt-2 hidden text-sm text-gray-500" data-chat-empty="contact-search">Penerima tidak ditemukan.</p>
            <div class="mt-3 max-h-96 space-y-1 overflow-y-auto" data-chat-recipient-list="contact-search">
                @forelse($contacts as $person)
                    <a href="{{ route('chat.index', ['with' => $person->id]) }}" data-chat-recipient="{{ mb_strtolower($person->name.' '.$person->username) }}" class="block rounded-lg px-3 py-2 text-sm {{ $contact?->id === $person->id ? 'bg-red-50 text-red-800' : 'hover:bg-gray-50' }}">
                        <span class="block font-bold">{{ $person->name }} ({{ $person->username }})</span>
                        <span class="block text-xs text-gray-500">{{ $person->cabangOlahraga?->nama ?? 'KONI' }} · {{ $person->roles->pluck('name')->map(fn ($role) => str_replace('_', ' ', $role))->join(', ') }}</span>
                        @if(($unreadBySender[$person->id] ?? 0) > 0)
                            <span class="mt-1 inline-flex min-w-5 items-center justify-center rounded-full bg-[#E60012] px-1.5 py-0.5 text-[10px] font-black text-white">
                                {{ $unreadBySender[$person->id] }} belum dibaca
                            </span>
                        @endif
                    </a>
                @empty
                    <p class="py-3 text-sm text-gray-500">Belum ada akun penerima aktif.</p>
                @endforelse
            </div>
        </section>

        <section class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5">
            @if($contact)
                <h3 class="font-black">Percakapan dengan {{ $contact->name }} ({{ $contact->username }})</h3>
                <div class="mt-4 space-y-3">
                    @forelse($messages->getCollection()->reverse() as $message)
                        <article class="rounded-xl p-3 text-sm {{ $message->sender_id === auth()->id() ? 'ml-6 bg-red-50' : 'mr-6 bg-gray-100' }}">
                            <p class="text-xs font-bold">{{ $message->sender_id === auth()->id() ? 'Anda' : $contact->name }} · {{ $message->created_at?->timezone(config('app.timezone'))->format('d M Y, H:i') }}</p>
                            @if($message->body)<p class="mt-2 whitespace-pre-line break-words">{{ $message->body }}</p>@endif
                            @if($message->attachment_path)<a href="{{ route('chat.download', $message) }}" class="mt-2 inline-block break-all font-bold text-red-700 underline">Unduh {{ $message->attachment_original_name }}</a>@endif
                            @if($message->sender_id === auth()->id())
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
                                        <form method="POST" action="{{ route('chat.update', $message) }}" class="mt-2 space-y-2">
                                            @csrf
                                            @method('PUT')
                                            <textarea name="body" rows="3" maxlength="3000" required class="w-full rounded-lg border-gray-300 text-sm">{{ $message->body }}</textarea>
                                            <button class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-bold text-gray-700">Simpan edit</button>
                                        </form>
                                    </details>
                                @endif
                                <form method="POST" action="{{ route('chat.destroy', $message) }}" class="mt-2 text-right" onsubmit="return confirm('Hapus pesan ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="text-xs font-bold text-red-700">Hapus pesan</button>
                                </form>
                            @endif
                        </article>
                    @empty
                        <p class="text-sm text-gray-500">Belum ada pesan dalam percakapan ini.</p>
                    @endforelse
                    {{ $messages->links() }}
                </div>
                <form method="POST" action="{{ route('chat.store') }}" enctype="multipart/form-data" class="mt-5 space-y-3 border-t border-gray-100 pt-4">
                    @csrf
                    <input type="hidden" name="mode" value="users">
                    <input type="hidden" name="user_ids[]" value="{{ $contact->id }}">
                    <label for="chat-body" class="block text-sm font-bold">Pesan</label>
                    <textarea id="chat-body" name="body" rows="3" maxlength="3000" class="w-full rounded-lg border-gray-300 text-sm" placeholder="Tulis pesan">{{ old('body') }}</textarea>
                    <label for="chat-attachment" class="block text-sm font-bold">Dokumen (opsional, maksimal 10 MB)</label>
                    <input id="chat-attachment" type="file" name="attachment" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" class="block w-full text-sm">
                    <button class="rounded-lg bg-[#E60012] px-4 py-2.5 text-sm font-bold text-white">Kirim pesan</button>
                </form>
            @else
                <p class="py-8 text-center text-sm text-gray-500">Pilih penerima untuk membuka percakapan.</p>
            @endif
        </section>
    </div>

    @if($canBroadcast)
        <section class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5">
            <h3 class="font-black">Kirim ke banyak penerima</h3>
            <p class="mt-1 text-sm text-gray-600">Setiap penerima menerima pesan secara pribadi dan tidak melihat penerima lainnya.</p>
            <form method="POST" action="{{ route('chat.store') }}" enctype="multipart/form-data" class="mt-4 space-y-4">
                @csrf
                <div>
                    <label for="broadcast-mode" class="mb-1 block text-sm font-bold">Tujuan</label>
                    <select id="broadcast-mode" name="mode" class="w-full rounded-lg border-gray-300 text-sm">
                        <option value="all_cabors" @selected(old('mode') === 'all_cabors')>Semua Cabor</option>
                        <option value="cabors" @selected(old('mode') === 'cabors')>Cabor terpilih</option>
                        <option value="admins" @selected(old('mode') === 'admins')>Admin terpilih</option>
                        <option value="users" @selected(old('mode') === 'users')>Akun terpilih</option>
                    </select>
                </div>
                <fieldset>
                    <legend class="text-sm font-bold">Admin terpilih <span class="font-normal text-gray-500">(hanya untuk tujuan Admin terpilih)</span></legend>
                    <p class="mt-1 text-xs text-gray-500">Daftar ini hanya menampilkan akun admin penerima. Admin Master, Atlet, dan Pelatih tidak ditampilkan.</p>
                    <label for="admin-recipient-search" class="mt-2 block text-xs font-bold text-gray-700">Cari nama atau username Admin</label>
                    <input id="admin-recipient-search" type="search" autocomplete="off" placeholder="Cari Admin" class="mt-1 w-full rounded-lg border-gray-300 text-sm" data-chat-recipient-search="admin-recipient-search">
                    <p class="mt-2 hidden text-sm text-gray-500" data-chat-empty="admin-recipient-search">Admin tidak ditemukan.</p>
                    <div class="mt-2 grid max-h-48 gap-2 overflow-y-auto sm:grid-cols-2" data-chat-recipient-list="admin-recipient-search">
                        @forelse($adminContacts as $admin)
                            <label class="text-sm" data-chat-recipient="{{ mb_strtolower($admin->name.' '.$admin->username) }}"><input type="checkbox" name="admin_ids[]" value="{{ $admin->id }}" @checked(in_array($admin->id, $oldAdminIds))> {{ $admin->name }} ({{ $admin->username }}) · {{ $admin->cabangOlahraga?->nama ?? 'KONI' }}</label>
                        @empty
                            <p class="text-sm text-gray-500">Tidak ada akun admin aktif.</p>
                        @endforelse
                    </div>
                </fieldset>
                <fieldset>
                    <legend class="text-sm font-bold">Cabor terpilih <span class="font-normal text-gray-500">(hanya untuk tujuan Cabor terpilih)</span></legend>
                    <div class="mt-2 grid max-h-48 gap-2 overflow-y-auto sm:grid-cols-2">
                        @forelse($cabors as $cabor)
                            <label class="text-sm"><input type="checkbox" name="cabor_ids[]" value="{{ $cabor->id }}" @checked(in_array($cabor->id, $oldCaborIds))> {{ $cabor->nama }}</label>
                        @empty
                            <p class="text-sm text-gray-500">Tidak ada Cabor dengan Admin atau Pengurus aktif.</p>
                        @endforelse
                    </div>
                </fieldset>
                <fieldset>
                    <legend class="text-sm font-bold">Akun terpilih <span class="font-normal text-gray-500">(hanya untuk tujuan akun terpilih)</span></legend>
                    <label for="account-recipient-search" class="mt-2 block text-xs font-bold text-gray-700">Cari nama atau username akun</label>
                    <input id="account-recipient-search" type="search" autocomplete="off" placeholder="Cari akun" class="mt-1 w-full rounded-lg border-gray-300 text-sm" data-chat-recipient-search="account-recipient-search">
                    <p class="mt-2 hidden text-sm text-gray-500" data-chat-empty="account-recipient-search">Akun tidak ditemukan.</p>
                    <div class="mt-2 grid max-h-48 gap-2 overflow-y-auto sm:grid-cols-2" data-chat-recipient-list="account-recipient-search">
                        @foreach($contacts as $person)
                            <label class="text-sm" data-chat-recipient="{{ mb_strtolower($person->name.' '.$person->username) }}"><input type="checkbox" name="user_ids[]" value="{{ $person->id }}" @checked(in_array($person->id, $oldUserIds))> {{ $person->name }} ({{ $person->username }}) · {{ $person->cabangOlahraga?->nama ?? 'KONI' }}</label>
                        @endforeach
                    </div>
                </fieldset>
                <div><label for="broadcast-body" class="mb-1 block text-sm font-bold">Pesan</label><textarea id="broadcast-body" name="body" rows="3" maxlength="3000" class="w-full rounded-lg border-gray-300 text-sm">{{ old('body') }}</textarea></div>
                <div><label for="broadcast-attachment" class="mb-1 block text-sm font-bold">Dokumen (opsional, maksimal 10 MB)</label><input id="broadcast-attachment" type="file" name="attachment" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" class="block w-full text-sm"></div>
                <button class="rounded-lg bg-[#E60012] px-4 py-2.5 text-sm font-bold text-white">Kirim ke penerima terpilih</button>
            </form>
        </section>
    @endif
</div>
<script>
        document.querySelectorAll('[data-chat-recipient-search]').forEach((input) => {
            const key = input.dataset.chatRecipientSearch;
            const list = document.querySelector(`[data-chat-recipient-list="${key}"]`);
            const empty = document.querySelector(`[data-chat-empty="${key}"]`);
            if (!list) {
                return;
            }

            const filterRecipients = () => {
                const query = input.value.trim().toLowerCase();
                let visible = 0;

                list.querySelectorAll('[data-chat-recipient]').forEach((recipient) => {
                    const matches = query === '' || recipient.dataset.chatRecipient.includes(query);
                    recipient.classList.toggle('hidden', !matches);
                    if (matches) {
                        visible++;
                    }
                });

                if (empty) {
                    empty.classList.toggle('hidden', visible > 0);
                }
            };

            input.addEventListener('input', filterRecipients);
            filterRecipients();
        });
</script>
@endsection
