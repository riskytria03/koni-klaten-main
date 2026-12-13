<?php

namespace App\Http\Controllers\Atlet;

use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Http\Controllers\Controller;
use App\Models\Atlet;
use App\Models\CustomField;
use App\Support\CustomFields\CustomFieldManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use App\Support\ProfileChanges\ProfileChangeSubmission;
use App\Support\ProfileChanges\ProfileChangeFileManager;

class AtletPanelController extends Controller
{
    private function profilMilikAkun(Request $request): ?Atlet
    {
        return $request->user()->atlet()->with('cabangOlahraga')->first();
    }

    public function dashboard(Request $request): View
    {
        $atlet = $this->profilMilikAkun($request);

        return view('atlet.dashboard', [
            'atlet' => $atlet,
            'user' => $request->user(),
        ]);
    }

    public function profil(Request $request): View
    {
        return view('atlet.profil', [
            'atlet' => $this->profilMilikAkun($request),
            'user' => $request->user(),
            'customFields' => CustomField::query()->forEntity('atlet')->orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function editProfil(Request $request): View|RedirectResponse
    {
        $atlet = $this->profilMilikAkun($request);

        if (!$atlet) {
            return redirect()->route('atlet.profil')
                ->with('error', 'Profil Atlet belum terhubung dengan akun Anda.');
        }

        return view('portal.profil-form', [
            'item' => $atlet,
            'jenis' => 'atlet',
            'routePrefix' => 'atlet',
            'layout' => 'layouts.atlet',
            'customFields' => app(CustomFieldManager::class)->activeFields('atlet'),
        ]);
    }
 
    public function updateProfil(Request $request): RedirectResponse
    {
        $atlet = $this->profilMilikAkun($request);

        if (!$atlet) {
            return redirect()->route('atlet.profil')
                ->with('error', 'Profil Atlet belum terhubung dengan akun Anda.');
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
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], $fieldManager->validationRules(
            'atlet',
            $atlet->custom_data ?? []
        )));

        $data['custom_data'] = $fieldManager->validatedValues(
            $request,
            'atlet',
            $atlet->custom_data ?? []
        );

        unset($data['foto']);

        $fileManager = app(ProfileChangeFileManager::class);
        $uploads = [];

        try {
            $uploads = $fileManager->storeUploads($request, 'atlet');

            if (!empty($uploads['foto_path'])) {
                $data['foto_path'] = $uploads['foto_path'];
            }

            if (!empty($uploads['custom_data'])) {
                $data['custom_data'] = array_merge(
                    $data['custom_data'],
                    $uploads['custom_data']
                );
            }

            app(ProfileChangeSubmission::class)->submit(
                $atlet,
                'atlet',
                (int) $request->user()->id,
                $data
            );
        } catch (\Throwable $exception) {
            if (!empty($uploads)) {
                $fileManager->deleteFiles($uploads);
            }

            throw $exception;
        }

        return redirect()
            ->route('atlet.profil')
            ->with(
                'success',
                'Pengajuan perubahan biodata berhasil dikirim dan menunggu persetujuan Admin KONI.'
            );
    }

    public function downloadCustomDocument(
        Request $request,
        string $field
    ): StreamedResponse {
        $atlet = $this->profilMilikAkun($request);

        abort_unless($atlet, 404);

        // Pastikan field benar-benar merupakan field dokumen atlet.
        $validField = CustomField::query()
            ->forEntity('atlet')
            ->where('field_key', $field)
            ->where('type', 'file')
            ->exists();

        abort_unless($validField, 404);

        $path = data_get(
            $atlet->custom_data ?? [],
            $field
        );

        // Dokumen hanya boleh diakses dari folder profil pemilik.
        $prefix = sprintf(
            'profile-documents/atlet/%d/',
            $atlet->id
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
