@php
    $chatUnreadCount = \App\Models\ChatMessage::query()
        ->where('recipient_id', auth()->id())
        ->whereNull('read_at')
        ->count();
    $suratUnreadCount = \App\Models\SuratMessage::query()
        ->whereNull('read_at')
        ->where(function ($query) {
            $query->where('recipient_id', auth()->id())
                ->orWhere(function ($legacy) {
                    $legacy->whereNull('recipient_id')->where('sender_id', '!=', auth()->id());
                });
        })
        ->count();
@endphp
<a
    href="{{ route('chat.index') }}"
    class="relative inline-flex shrink-0 items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-xs font-bold text-gray-700 transition hover:border-[#E60012] hover:bg-red-50 hover:text-[#E60012]"
    aria-label="Chat pribadi{{ $chatUnreadCount > 0 ? ', '.$chatUnreadCount.' pesan belum dibaca' : '' }}"
>
    <span aria-hidden="true" class="text-base">💬</span>
    <span class="hidden sm:inline">Chat</span>
    @if($chatUnreadCount > 0)
        <span class="inline-flex min-w-5 items-center justify-center rounded-full bg-[#E60012] px-1.5 py-0.5 text-[10px] font-black text-white">
            {{ $chatUnreadCount > 99 ? '99+' : $chatUnreadCount }}
        </span>
    @endif
</a>
<a
    href="{{ route('messages.index') }}"
    class="relative inline-flex shrink-0 items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-xs font-bold text-gray-700 transition hover:border-[#E60012] hover:bg-red-50 hover:text-[#E60012]"
    aria-label="Surat"
>
    <span aria-hidden="true" class="text-base">✉️</span>
    <span class="hidden sm:inline">Surat</span>
    @if($suratUnreadCount > 0)
        <span class="inline-flex min-w-5 items-center justify-center rounded-full bg-[#E60012] px-1.5 py-0.5 text-[10px] font-black text-white">
            {{ $suratUnreadCount > 99 ? '99+' : $suratUnreadCount }}
        </span>
    @endif
</a>
