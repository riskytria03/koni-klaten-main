<?php

namespace App\Http\Controllers\Pelatih;

use App\Http\Controllers\Controller;
use App\Models\CustomField;
use App\Models\Pelatih;
use App\Support\CustomFields\CustomFieldManager;
use App\Support\ProfileChanges\ProfileChangeFileManager;
use App\Support\ProfileChanges\ProfileChangeSubmission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PelatihPanelController extends Controller
{
    private function profilMilikAkun(Request $request): ?Pelatih
    {
        return $request->user()->pelatih()->with('cabangOlahraga')->first();
    }

    public function dashboard(Request $request): View
    {
        return view('pelatih.dashboard', [
            'user' => $request->user(),
            'pelatih' => $this->profilMilikAkun($request),
            'customFields' => CustomField::query()->forEntity('pelatih')->orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function profil(Request $request): View
    {
        return view('pelatih.profil', [
            'user' => $request->user(),
            'pelatih' => $this->profilMilikAkun($request),
            'customFields' => CustomField::query()->forEntity('pelatih')->orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function editProfil(Request $request): View|RedirectResponse
    {
        $pelatih = $this->profilMilikAkun($request);

        if (! $pelatih) {
            return redirect()->route('pelatih.profil')
                ->with('error', 'Profil Pelatih belum terhubung dengan akun Anda.');
        }

        return view('portal.profil-form', [
            'item' => $pelatih,
            'jenis' => 'pelatih',
            'routePrefix' => 'pelatih',
            'layout' => 'layouts.pelatih',
            'customFields' => app(CustomFieldManager::class)->activeFields('pelatih'),
        ]);
    }

    public function updateProfil(Request $request): RedirectResponse
    {
        $pelatih = $this->profilMilikAkun($request);

        if (! $pelatih) {
            return redirect()->route('pelatih.profil')
                ->with('error', 'Profil Pelatih belum terhubung dengan akun Anda.');
        }

        $fieldManager = app(CustomFieldManager::class);

        $data = $request->validate(array_merge([
            'nama_lengkap' => ['required', 'string', 'max:150'],
            'jenis_kelamin' => ['required', Rule::in(['L', 'P'])],
            'tempat_lahir' => ['nullable', 'string', 'max:100'],
            'tanggal_lahir' => ['nullable', 'date', 'before_or_equal:today'],
            'alamat' => ['nullable', 'string', 'max:2000'],
            'no_telepon' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'pendidikan_terakhir' => ['nullable', 'string', 'max:150'],
            'spesialisasi' => ['nullable', 'string', 'max:150'],
            'sertifikasi' => ['nullable', 'string', 'max:5000'],
            'pengalaman_tahun' => ['nullable', 'integer', 'min:0', 'max:60'],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], $fieldManager->validationRules(
            'pelatih',
            $pelatih->custom_data ?? []
        )
        ));

        $data['custom_data'] = $fieldManager->validatedValues(
            $request,
            'pelatih',
            $pelatih->custom_data ?? []
        );

        unset($data['foto']);

        $fileManager = app(ProfileChangeFileManager::class);
        $uploads = [];

        try {
            $uploads = $fileManager->storeUploads($request, 'pelatih');

            if (! empty($uploads['foto_path'])) {
                $data['foto_path'] = $uploads['foto_path'];
            }

            if (! empty($uploads['custom_data'])) {
                $data['custom_data'] = array_merge(
                    $data['custom_data'],
                    $uploads['custom_data']
                );
            }

            app(ProfileChangeSubmission::class)->submit(
                $pelatih,
                'pelatih',
                (int) $request->user()->id,
                $data
            );
        } catch (\Throwable $exception) {
            if (! empty($uploads)) {
                $fileManager->deleteFiles($uploads);
            }

            throw $exception;
        }

        return redirect()
            ->route('pelatih.profil')
            ->with(
                'success',
                'Pengajuan perubahan biodata berhasil dikirim dan menunggu persetujuan Admin KONI.'
            );
    }

    public function downloadCustomDocument(
        Request $request,
        string $field
    ): StreamedResponse {
        $pelatih = $this->profilMilikAkun($request);

        abort_unless($pelatih, 404);

        // Pastikan field merupakan field dokumen khusus pelatih.
        $validField = CustomField::query()
            ->forEntity('pelatih')
            ->where('field_key', $field)
            ->where('type', 'file')
            ->exists();

        abort_unless($validField, 404);

        $path = data_get(
            $pelatih->custom_data ?? [],
            $field
        );

        // Dokumen hanya boleh diakses pemilik profil.
        $prefix = sprintf(
            'profile-documents/pelatih/%d/',
            $pelatih->id
        );

        abort_unless(
            is_string($path)
            && str_starts_with($path, $prefix),
            404
        );

        abort_unless(
            Storage::disk('local')->exists($path),
            404
        );

        return Storage::disk('local')->download(
            $path,
            basename($path)
        );
    }
}
