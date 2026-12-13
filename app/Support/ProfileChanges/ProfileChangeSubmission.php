<?php

namespace App\Support\ProfileChanges;

use App\Models\Atlet;
use App\Models\Pelatih;
use App\Models\ProfileChangeRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProfileChangeSubmission
{
    public function submit(
        Atlet|Pelatih $profile,
        string $entityType,
        int $userId,
        array $data
    ): ProfileChangeRequest {
        if (! in_array($entityType, ['atlet', 'pelatih'], true)) {
            throw new \InvalidArgumentException('Jenis profil tidak valid.');
        }

        return DB::transaction(function () use (
            $profile,
            $entityType,
            $userId,
            $data
        ) {
            $lockedProfile = $profile->newQuery()
                ->whereKey($profile->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $pending = ProfileChangeRequest::query()
                ->where('entity_type', $entityType)
                ->where('entity_id', $lockedProfile->getKey())
                ->where('status', ProfileChangeRequest::STATUS_PENDING)
                ->exists();

            if ($pending) {
                throw ValidationException::withMessages([
                    'profile' => 'Masih ada pengajuan perubahan biodata yang menunggu persetujuan Admin KONI. Tunggu hingga pengajuan tersebut diproses.',
                ]);
            }

            return ProfileChangeRequest::query()->create([
                'entity_type' => $entityType,
                'entity_id' => $lockedProfile->getKey(),
                'user_id' => $userId,
                'submitted_data' => $data,
                'status' => ProfileChangeRequest::STATUS_PENDING,
            ]);
        });
    }
}
