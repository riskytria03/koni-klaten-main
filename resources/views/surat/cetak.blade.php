<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $surat->perihal }} · {{ $letterhead['nama_singkat'] ?? 'KONI Klaten' }}</title>
    <style>
        body { margin: 0; background: #f3f4f6; color: #111827; font-family: Arial, sans-serif; }
        .toolbar { padding: 16px; text-align: center; }
        .toolbar button, .toolbar .back-to-previous { border: 0; border-radius: 6px; background: #b91c1c; color: white; cursor: pointer; font-weight: 700; padding: 10px 16px; text-decoration: none; }
        .page { box-sizing: border-box; width: 210mm; min-height: 297mm; margin: 0 auto 24px; padding: 22mm 24mm; background: white; }
        .letterhead { display: flex; align-items: center; justify-content: center; gap: 18px; border-bottom: 3px solid #111827; padding-bottom: 14px; text-align: center; }
        .letterhead img { width: 82px; height: 82px; object-fit: contain; }
        .letterhead h1 { margin: 0; font-size: 19px; text-transform: uppercase; }
        .letterhead p { margin: 5px 0 0; font-size: 12px; }
        .unit { margin: 10px 0 22px; text-align: center; font-size: 12px; }
        .meta { margin: 24px 0; font-size: 14px; line-height: 1.7; }
        .recipient { margin: 26px 0; font-size: 14px; line-height: 1.7; }
        .body { font-size: 14px; line-height: 1.8; }
        .body p { margin: 0 0 12px; }
        .body table { width: 100%; border-collapse: collapse; }
        .body td, .body th { border: 1px solid #9ca3af; padding: 6px; }
        @page { size: A4; margin: 0; }
        @media print {
            body { background: white; }
            .toolbar { display: none; }
            .page { width: auto; min-height: 0; margin: 0; padding: 20mm 24mm; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        @include('partials.back-to-previous')
        <button type="button" onclick="window.print()">Cetak / Simpan sebagai PDF</button>
        <span> Pada dialog cetak, pilih “Simpan sebagai PDF” untuk menyimpan berkas.</span>
    </div>
    <main class="page">
        <header class="letterhead">
            @if (!empty($letterhead['logo_path']))
                <img src="{{ asset('storage/'.$letterhead['logo_path']) }}" alt="Logo KONI">
            @endif
            <div>
                <h1>{{ $letterhead['nama_organisasi'] ?? 'Komite Olahraga Nasional Indonesia Kabupaten Klaten' }}</h1>
                @if (!empty($letterhead['alamat']))
                    <p>{{ $letterhead['alamat'] }}</p>
                @endif
            </div>
        </header>
        @if ($surat->unit_name || $surat->unit_address)
            <div class="unit">
                @if ($surat->unit_name)<strong>{{ $surat->unit_name }}</strong>@endif
                @if ($surat->unit_address)<div>{{ $surat->unit_address }}</div>@endif
            </div>
        @endif

        <div class="meta">
            <div>Nomor: {{ $surat->nomor_surat ?: '-' }}</div>
            <div>Lampiran: {{ $surat->file_original_name ? '1 berkas' : '-' }}</div>
            <div>Perihal: <strong>{{ $surat->perihal }}</strong></div>
        </div>
        <div class="recipient">
            <div>Kepada Yth.</div>
            <strong>{{ $surat->penerima_nama ?: '-' }}</strong>
            @if ($surat->penerima_alamat)
                <div>{{ $surat->penerima_alamat }}</div>
            @endif
        </div>
        <article class="body">{!! $safeBodyHtml !!}</article>
        <p style="margin-top: 30px; text-align: right;">Klaten, {{ $surat->tanggal_surat?->translatedFormat('d F Y') }}</p>
    </main>
</body>
</html>
