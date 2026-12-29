<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Atlet;
use App\Models\CustomField;
use App\Models\Pelatih;
use App\Models\ProfileChangeRequest;
use App\Support\ProfileChanges\ProfileChangeFileManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfileChangeRequestController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status', 'pending');

        $requests = ProfileChangeRequest::query()
            ->with(['user', 'reviewer'])
            ->when(
                in_array($status, ['pending', 'approved', 'rejected'], true),
                fn ($query) => $query->where('status', $status)
            )
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return view('admin.profile-changes.index', [
            'requests' => $requests,
            'status' => $status,
        ]);
    }

    public function show(
        ProfileChangeRequest $profileChangeRequest
    ): View {
        $profileChangeRequest->load(['user', 'reviewer']);

        $profile = $this->getProfile($profileChangeRequest);

        abort_unless($profile, 404);

        return view('admin.profile-changes.show', [
            'changeRequest' => $profileChangeRequest,
            'profile' => $profile,
            'submitted' => $profileChangeRequest->submitted_data ?? [],
            'customFields' => CustomField::query()
                ->forEntity($profileChangeRequest->entity_type)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(),
        ]);
    }

    public function decide(
        Request $request,
        ProfileChangeRequest $profileChangeRequest
    ): RedirectResponse {
        $validated = $request->validate([
            'decision' => [
                'required',
                Rule::in(['approved', 'rejected']),
            ],
            'review_notes' => [
                Rule::requiredIf(
                    $request->input('decision') === 'rejected'
                ),
                'nullable',
                'string',
                'max:3000',
            ],
        ]);

        $decision = $validated['decision'];

        $fileManager = app(ProfileChangeFileManager::class);

        $oldPhoto = null;
        $newPhotoPath = null;
        $promotedDocuments = [];
        $cleanupData = [];

        try {
            DB::transaction(function () use (
                $profileChangeRequest,
                $request,
                $validated,
                $fileManager,
                &$oldPhoto,
                &$newPhotoPath,
                &$promotedDocuments,
                &$cleanupData
            ) {
                $change = ProfileChangeRequest::query()
                    ->whereKey($profileChangeRequest->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $change->isPending()) {
                    abort(409, 'Pengajuan ini sudah pernah diproses.');
                }

                $profile = $this->getProfile($change);

                abort_unless($profile, 404);

                $data = $change->submitted_data ?? [];
                $cleanupData = $data;

                if ($validated['decision'] === 'approved') {
                    $allowed = $change->entity_type === 'atlet'
                        ? [
                            'nama_lengkap',
                            'jenis_kelamin',
                            'tempat_lahir',
                            'tanggal_lahir',
                            'alamat',
                            'no_telepon',
                            'email',
                            'foto_path',
                            'custom_data',
                        ]
                        : [
                            'nama_lengkap',
                            'jenis_kelamin',
                            'tempat_lahir',
                            'tanggal_lahir',
                            'alamat',
                            'no_telepon',
                            'email',
                            'pendidikan_terakhir',
                            'spesialisasi',
                            'sertifikasi',
                            'pengalaman_tahun',
                            'foto_path',
                            'custom_data',
                        ];

                    $updates = array_intersect_key(
                        $data,
                        array_flip($allowed)
                    );

                    // Pindahkan dokumen tambahan ke penyimpanan permanen privat.
                    $promotedDocuments = $fileManager->promoteDocuments(
                        $data,
                        $profile->custom_data ?? [],
                        $change->entity_type,
                        (int) $profile->getKey()
                    );

                    $updates['custom_data'] =
                        $promotedDocuments['custom_data'];

                    // Pindahkan foto profil ke penyimpanan foto yang sudah digunakan.
                    if (! empty($updates['foto_path'])) {
                        $temporaryPhoto = $updates['foto_path'];

                        $temporaryPrefix =
                            'profile-change-requests/'.$change->entity_type.'/';

                        if (
                            ! is_string($temporaryPhoto)
                            || ! str_starts_with(
                                $temporaryPhoto,
                                $temporaryPrefix
                            )
                        ) {
                            throw new RuntimeException(
                                'Lokasi foto pengajuan tidak valid.'
                            );
                        }

                        $source = Storage::disk('local');
                        $destination = Storage::disk('public');

                        if (! $source->exists($temporaryPhoto)) {
                            throw new RuntimeException(
                                'Foto pengajuan tidak ditemukan.'
                            );
                        }

                        $newPhotoPath = $change->entity_type.'/'.basename(
                            $temporaryPhoto
                        );

                        $stream = $source->readStream($temporaryPhoto);

                        if ($stream === false) {
                            throw new RuntimeException(
                                'Foto pengajuan gagal dibaca.'
                            );
                        }

                        try {
                            if (! $destination->put($newPhotoPath, $stream)) {
                                throw new RuntimeException(
                                    'Foto profil gagal dipindahkan.'
                                );
                            }
                        } finally {
                            if (is_resource($stream)) {
                                fclose($stream);
                            }
                        }

                        $oldPhoto = $profile->foto_path;
                        $updates['foto_path'] = $newPhotoPath;
                    }

                    $profile->update($updates);

                    // Nama akun mengikuti nama profil.
                    // Username login tidak diubah.
                    if ($profile->user) {
                        $profile->user->update([
                            'name' => $profile->nama_lengkap,
                        ]);
                    }
                }

                $change->update([
                    'status' => $validated['decision'],
                    'reviewed_by' => $request->user()->id,
                    'reviewed_at' => now(),
                    'review_notes' => $validated['review_notes'] ?? null,
                ]);
            });
        } catch (\Throwable $exception) {
            // Bersihkan dokumen permanen jika transaksi database gagal.
            if (! empty($promotedDocuments['permanent_paths'])) {
                $fileManager->deletePaths(
                    $promotedDocuments['permanent_paths'],
                    ['profile-documents/']
                );
            }

            // Bersihkan foto baru jika transaksi gagal.
            if ($newPhotoPath) {
                Storage::disk('public')->delete($newPhotoPath);
            }

            throw $exception;
        }

        if ($decision === 'approved') {
            // Hapus seluruh file sementara setelah persetujuan berhasil.
            $fileManager->deleteFiles($cleanupData);

            // Hapus dokumen lama yang berhasil diganti.
            if (! empty($promotedDocuments['old_paths'])) {
                $fileManager->deletePaths(
                    $promotedDocuments['old_paths'],
                    ['profile-documents/']
                );
            }

            // Hapus foto lama setelah foto baru berhasil disimpan.
            if ($oldPhoto) {
                Storage::disk('public')->delete($oldPhoto);
            }
        } else {
            // Pengajuan ditolak: hapus seluruh dokumen sementara.
            $fileManager->deleteFiles($cleanupData);
        }

        return redirect()
            ->route('admin.profile-changes.index')
            ->with(
                'success',
                $decision === 'approved'
                    ? 'Perubahan biodata berhasil disetujui.'
                    : 'Pengajuan perubahan biodata berhasil ditolak.'
            );
    }

    public function downloadDocument(
        ProfileChangeRequest $profileChangeRequest,
        string $field
    ): StreamedResponse {
        abort_unless(
            $profileChangeRequest->entity_type === 'atlet'
            || $profileChangeRequest->entity_type === 'pelatih',
            404
        );

        $data = $profileChangeRequest->submitted_data ?? [];

        $path = data_get($data, 'custom_data.'.$field);

        abort_unless(
            is_string($path)
            && str_starts_with(
                $path,
                'profile-change-requests/'.$profileChangeRequest->entity_type.'/'
            ),
            404
        );

        abort_unless(
            Storage::disk('local')->exists($path),
            404
        );

        $filename = basename($path);

        return Storage::disk('local')->download(
            $path,
            $filename
        );
    }

    private function getProfile(
        ProfileChangeRequest $change
    ): Atlet|Pelatih|null {
        return match ($change->entity_type) {
            'atlet' => Atlet::with('user', 'cabangOlahraga')
                ->find($change->entity_id),

            'pelatih' => Pelatih::with('user', 'cabangOlahraga')
                ->find($change->entity_id),

            default => null,
        };
    }
}
