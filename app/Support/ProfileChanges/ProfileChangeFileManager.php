<?php

namespace App\Support\ProfileChanges;

use App\Models\CustomField;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ProfileChangeFileManager
{
    public function storeUploads(
        Request $request,
        string $entityType
    ): array {
        if (! in_array($entityType, ['atlet', 'pelatih'], true)) {
            throw new RuntimeException('Jenis profil tidak valid.');
        }

        $files = [];

        try {
            if ($request->hasFile('foto')) {
                $files['foto_path'] = $this->store(
                    $request->file('foto'),
                    $entityType
                );
            }

            $files['custom_data'] = $this->storeCustomDataUploads(
                $request,
                $entityType
            );

            return $files;
        } catch (Throwable $exception) {
            $this->deleteFiles($files);
            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $existingData
     * @return array{
     *     custom_data: array<string, mixed>,
     *     temporary_paths: list<string>,
     *     permanent_paths: list<string>,
     *     old_paths: list<string>
     * }
     */
    public function storeProfileDocuments(
        Request $request,
        string $entityType,
        int $profileId,
        array $existingData
    ): array {
        $uploads = $this->storeCustomDataUploads($request, $entityType);

        if ($uploads === []) {
            return [
                'custom_data' => $existingData,
                'temporary_paths' => [],
                'permanent_paths' => [],
                'old_paths' => [],
            ];
        }

        try {
            return $this->promoteDocuments(
                ['custom_data' => array_merge($existingData, $uploads)],
                ['custom_data' => $existingData],
                $entityType,
                $profileId
            );
        } catch (Throwable $exception) {
            $this->deleteFiles(['custom_data' => $uploads]);
            throw $exception;
        }
    }

    private function storeCustomDataUploads(
        Request $request,
        string $entityType
    ): array {
        $files = [];
        $allowedFields = CustomField::query()
            ->forEntity($entityType)
            ->active()
            ->where('type', 'file')
            ->pluck('field_key')
            ->all();

        try {
            foreach ($request->file('custom_data', []) as $key => $file) {
                if (! $file) {
                    continue;
                }

                if (! in_array((string) $key, $allowedFields, true)) {
                    throw ValidationException::withMessages([
                        'custom_data' => 'Dokumen diunggah pada field yang tidak valid.',
                    ]);
                }

                if (! $file->isValid()) {
                    throw new RuntimeException(
                        'Dokumen tambahan gagal diunggah.'
                    );
                }

                $files[$key] = $this->store($file, $entityType);
            }

            return $files;
        } catch (Throwable $exception) {
            $this->deleteFiles(['custom_data' => $files]);
            throw $exception;
        }
    }

    private function store($file, string $entityType): string
    {
        $path = $file->store(
            'profile-change-requests/'.$entityType,
            'local'
        );

        if (! $path) {
            throw new RuntimeException(
                'Gagal menyimpan dokumen pengajuan.'
            );
        }

        return $path;
    }

    /**
     * Memindahkan dokumen tambahan baru ke penyimpanan permanen privat.
     * Dokumen lama tetap dipertahankan jika tidak diganti.
     */
    public function promoteDocuments(
        array $submittedData,
        array $existingData,
        string $entityType,
        int $profileId
    ): array {
        if (! in_array($entityType, ['atlet', 'pelatih'], true)) {
            throw new RuntimeException('Jenis profil tidak valid.');
        }

        $disk = Storage::disk('local');

        $customData = $submittedData['custom_data'] ?? [];
        $oldCustomData = $existingData['custom_data'] ?? [];

        if (! is_array($customData)) {
            $customData = [];
        }

        if (! is_array($oldCustomData)) {
            $oldCustomData = [];
        }

        $temporaryPaths = [];
        $permanentPaths = [];
        $oldPaths = [];

        try {
            foreach ($customData as $key => $path) {
                $temporaryPrefix =
                    'profile-change-requests/'.$entityType.'/';

                if (
                    ! is_string($path)
                    || ! str_starts_with($path, $temporaryPrefix)
                ) {
                    continue;
                }

                if (! $disk->exists($path)) {
                    throw new RuntimeException(
                        'Dokumen pengajuan tidak ditemukan: '.$key
                    );
                }

                $extension = strtolower(
                    pathinfo($path, PATHINFO_EXTENSION)
                );

                if (! in_array(
                    $extension,
                    ['pdf', 'jpg', 'jpeg', 'png'],
                    true
                )) {
                    throw new RuntimeException(
                        'Format dokumen tidak diizinkan.'
                    );
                }

                $newPath = sprintf(
                    'profile-documents/%s/%d/%s.%s',
                    $entityType,
                    $profileId,
                    Str::uuid(),
                    $extension
                );

                if (! $disk->copy($path, $newPath)) {
                    throw new RuntimeException(
                        'Dokumen gagal dipindahkan ke penyimpanan permanen.'
                    );
                }

                $temporaryPaths[] = $path;
                $permanentPaths[] = $newPath;

                $customData[$key] = $newPath;

                $oldPath = $oldCustomData[$key] ?? null;

                $oldPrefix = sprintf(
                    'profile-documents/%s/%d/',
                    $entityType,
                    $profileId
                );

                if (
                    is_string($oldPath)
                    && str_starts_with($oldPath, $oldPrefix)
                    && $oldPath !== $newPath
                ) {
                    $oldPaths[] = $oldPath;
                }
            }

            return [
                'custom_data' => $customData,
                'temporary_paths' => $temporaryPaths,
                'permanent_paths' => $permanentPaths,
                'old_paths' => array_values(array_unique($oldPaths)),
            ];
        } catch (Throwable $exception) {
            $this->deletePaths($permanentPaths);
            throw $exception;
        }
    }

    /**
     * Menghapus file sementara dari pengajuan.
     */
    public function deleteFiles(array $data): void
    {
        $paths = [];

        if (! empty($data['foto_path'])) {
            $paths[] = $data['foto_path'];
        }

        foreach (($data['custom_data'] ?? []) as $value) {
            if (
                is_string($value)
                && str_starts_with(
                    $value,
                    'profile-change-requests/'
                )
            ) {
                $paths[] = $value;
            }
        }

        $this->deletePaths($paths, [
            'profile-change-requests/',
        ]);
    }

    /**
     * Menghapus file berdasarkan daftar path yang telah diverifikasi.
     */
    public function deletePaths(
        array $paths,
        array $allowedPrefixes = [
            'profile-change-requests/',
            'profile-documents/',
        ]
    ): void {
        $disk = Storage::disk('local');

        foreach (array_unique($paths) as $path) {
            if (! is_string($path)) {
                continue;
            }

            foreach ($allowedPrefixes as $prefix) {
                if (str_starts_with($path, $prefix)) {
                    $disk->delete($path);
                    break;
                }
            }
        }
    }
}
