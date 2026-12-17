<div aria-hidden="true" class="pointer-events-none absolute inset-0 z-0 overflow-hidden rounded-[inherit]">
    <img
        src="{{ $dashboardBackgroundUrl }}"
        alt=""
        class="h-full w-full object-cover"
        style="object-position: {{ $dashboardBackgroundPosition }}"
    >
    <div class="absolute inset-0 bg-black" style="opacity: {{ $dashboardOverlayOpacity / 100 }}"></div>
    <div class="absolute inset-0 bg-gradient-to-r from-[#3D0008]/75 via-[#3D0008]/30 to-transparent"></div>
</div>
