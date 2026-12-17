<?php

namespace App\Http\Controllers;

use App\Models\InformasiBeranda;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as ValidationValidator;
use Illuminate\View\View;

class InformasiBerandaController extends Controller
{
    public function index(Request $request): View
    {
        $items = InformasiBeranda::query()
            ->orderByDesc('tanggal_mulai')
            ->orderByDesc('created_at')
            ->paginate(15);

        return view('informasi-beranda.index', $this->viewData($request) + compact('items'));
    }

    public function create(Request $request): View
    {
        $jenis = $request->query('jenis');
        abort_unless(in_array($jenis, [
            InformasiBeranda::TYPE_JADWAL_LATIHAN,
            InformasiBeranda::TYPE_PEMINJAMAN_TEMPAT,
        ], true), 404);

        $item = new InformasiBeranda([
            'jenis' => $jenis,
            'is_published' => true,
            'hari_latihan' => [],
        ]);

        return view('informasi-beranda.create', $this->viewData($request) + compact('item'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatedData($request);
        $jenis = $validated['jenis'];
        unset($validated['jenis']);

        if ($jenis === InformasiBeranda::TYPE_JADWAL_LATIHAN) {
            $validated['tanggal_selesai'] = CarbonImmutable::parse($validated['tanggal_mulai'])
                ->addDays(6)
                ->toDateString();
        } else {
            $validated['hari_latihan'] = null;
        }

        $validated['is_published'] = $request->boolean('is_published');
        $validated['created_by'] = $request->user()->id;
        $validated['updated_by'] = $request->user()->id;
        $validated['jenis'] = $jenis;

        InformasiBeranda::create($validated);

        return redirect()
            ->route($this->routePrefix($request).'.informasi-beranda.index')
            ->with('success', 'Informasi beranda berhasil ditambahkan.');
    }

    public function edit(Request $request, InformasiBeranda $informasiBeranda): View
    {
        return view('informasi-beranda.edit', $this->viewData($request) + [
            'item' => $informasiBeranda,
        ]);
    }

    public function update(Request $request, InformasiBeranda $informasiBeranda): RedirectResponse
    {
        $validated = $this->validatedData($request, $informasiBeranda);

        if ($informasiBeranda->jenis === InformasiBeranda::TYPE_JADWAL_LATIHAN) {
            $validated['tanggal_selesai'] = CarbonImmutable::parse($validated['tanggal_mulai'])
                ->addDays(6)
                ->toDateString();
        } else {
            $validated['hari_latihan'] = null;
        }

        $validated['is_published'] = $request->boolean('is_published');
        $validated['updated_by'] = $request->user()->id;

        $informasiBeranda->update($validated);

        return redirect()
            ->route($this->routePrefix($request).'.informasi-beranda.index')
            ->with('success', 'Informasi beranda berhasil diperbarui.');
    }

    public function destroy(Request $request, InformasiBeranda $informasiBeranda): RedirectResponse
    {
        $informasiBeranda->delete();

        return redirect()
            ->route($this->routePrefix($request).'.informasi-beranda.index')
            ->with('success', 'Informasi beranda berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(Request $request, ?InformasiBeranda $item = null): array
    {
        $jenis = $item?->jenis ?? $request->input('jenis');
        $isJadwalLatihan = $jenis === InformasiBeranda::TYPE_JADWAL_LATIHAN;

        $rules = [
            'judul' => ['required', 'string', 'max:180'],
            'lokasi' => $isJadwalLatihan
                ? ['required', 'string', Rule::in(['Saroga 1', 'Saroga 2'])]
                : ['required', 'string', 'max:180'],
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => $isJadwalLatihan
                ? ['prohibited']
                : ['required', 'date', 'after_or_equal:tanggal_mulai'],
            'hari_latihan' => $isJadwalLatihan
                ? ['required', 'array', 'min:1']
                : ['prohibited'],
            'hari_latihan.*' => ['string', Rule::in(array_keys(InformasiBeranda::HARI_OPTIONS))],
            'waktu_mulai' => $isJadwalLatihan
                ? ['required', 'date_format:H:i']
                : ['nullable', 'date_format:H:i', 'required_with:waktu_selesai'],
            'waktu_selesai' => $isJadwalLatihan
                ? ['required', 'date_format:H:i', 'after:waktu_mulai']
                : ['nullable', 'date_format:H:i', 'after:waktu_mulai', 'required_with:waktu_mulai'],
            'deskripsi' => ['nullable', 'string', 'max:5000'],
            'is_published' => ['nullable', 'boolean'],
        ];

        if ($item === null) {
            $rules['jenis'] = [
                'required',
                Rule::in([
                    InformasiBeranda::TYPE_JADWAL_LATIHAN,
                    InformasiBeranda::TYPE_PEMINJAMAN_TEMPAT,
                ]),
            ];
        }

        $validator = Validator::make($request->all(), $rules);
        $validator->after(function (ValidationValidator $validator) use ($jenis, $request): void {
            if ($jenis !== InformasiBeranda::TYPE_PEMINJAMAN_TEMPAT
                || $validator->errors()->hasAny(['tanggal_mulai', 'tanggal_selesai'])) {
                return;
            }

            $tanggalMulai = CarbonImmutable::parse($request->input('tanggal_mulai'));
            $tanggalSelesai = CarbonImmutable::parse($request->input('tanggal_selesai'));

            if ($tanggalSelesai->greaterThan($tanggalMulai->addMonthNoOverflow())) {
                $validator->errors()->add('tanggal_selesai', 'Peminjaman tempat maksimal berlangsung satu bulan.');
            }
        });

        return $validator->validate();
    }

    /**
     * @return array<string, mixed>
     */
    private function viewData(Request $request): array
    {
        $routePrefix = $this->routePrefix($request);

        return [
            'layout' => $routePrefix === 'admin' ? 'layouts.admin' : 'layouts.staff',
            'routePrefix' => $routePrefix,
            'dayOptions' => InformasiBeranda::HARI_OPTIONS,
            'typeLabels' => [
                InformasiBeranda::TYPE_JADWAL_LATIHAN => 'Jadwal Penggunaan Tempat Latihan',
                InformasiBeranda::TYPE_PEMINJAMAN_TEMPAT => 'Peminjaman tempat',
            ],
        ];
    }

    private function routePrefix(Request $request): string
    {
        foreach (['admin', 'staff'] as $prefix) {
            if ($request->routeIs($prefix.'.informasi-beranda.*')) {
                return $prefix;
            }
        }

        abort(403);
    }
}
