@php
    $displayValues = $profile->custom_data ?? [];

    $displayFields = ($customFields ?? collect())->filter(
        fn ($field) => array_key_exists($field->field_key, $displayValues)
    );

    $isAtlet = $profile instanceof \App\Models\Atlet;

    $entityType = $isAtlet ? 'atlet' : 'pelatih';

    $documentRoute = $isAtlet
        ? 'atlet.profil.document'
        : 'pelatih.profil.document';

    $documentPrefix = sprintf(
        'profile-documents/%s/%d/',
        $entityType,
        $profile->id
    );
@endphp

@if($displayFields->isNotEmpty())
    <section class="mt-6 rounded-xl border border-gray-200 bg-white p-6">
        <h3 class="mb-5 border-b border-gray-100 pb-4 font-black">
            Informasi Tambahan
        </h3>

        <dl class="grid gap-5 sm:grid-cols-2">
            @foreach($displayFields as $field)
                @php
                    $value = $displayValues[$field->field_key];
                @endphp

                <div>
                    <dt class="text-xs font-semibold text-gray-500">
                        {{ $field->label }}
                    </dt>

                    <dd class="mt-1 whitespace-pre-line break-words text-sm">
                        @if($field->type === 'file')

                            @if(
                                is_string($value)
                                && str_starts_with($value, $documentPrefix)
                            )
                                <a
                                    href="{{ route($documentRoute, ['field' => $field->field_key]) }}"
                                    class="inline-flex items-center gap-2 rounded-lg bg-blue-50 px-3 py-2 font-semibold text-blue-700 hover:bg-blue-100"
                                >
                                    <svg
                                        xmlns="http://www.w3.org/2000/svg"
                                        class="h-4 w-4"
                                        fill="none"
                                        viewBox="0 0 24 24"
                                        stroke="currentColor"
                                        stroke-width="2"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            d="M12 10v6m0 0l-3-3m3 3l3-3m5 3v3a2 2 0 01-2 2H6a2 2 0 01-2-2v-3"
                                        />
                                    </svg>

                                    Unduh Dokumen
                                </a>
                            @else
                                <span class="text-gray-400">
                                    Dokumen belum tersedia
                                </span>
                            @endif

                        @elseif(is_bool($value))

                            {{ $value ? 'Ya' : 'Tidak' }}

                        @else

                            {{ is_scalar($value) ? ($value !== '' ? $value : '-') : '-' }}

                        @endif
                    </dd>
                </div>
            @endforeach
        </dl>
    </section>
@endif
