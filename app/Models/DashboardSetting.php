<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DashboardSetting extends Model
{
    protected $fillable = [
        'backdrop_path',
        'dashboard_backdrops',
        'overlay_opacity',
        'background_position',
        'chat_athlete_coach_enabled',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'dashboard_backdrops' => 'array',
            'overlay_opacity' => 'integer',
            'chat_athlete_coach_enabled' => 'boolean',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function current(): self
    {
        return static::query()->firstOrCreate(
            ['id' => 1],
            [
                'overlay_opacity' => 55,
                'background_position' => 'center',
            ],
        );
    }

    public static function dashboardOptions(): array
    {
        return [
            'admin_koni' => 'Admin Master KONI',
            'ketua_koni' => 'Ketua KONI',
            'sekretaris_koni' => 'Sekretaris KONI',
            'staff_koni' => 'Staff KONI',
            'admin_cabor' => 'Admin Cabang Olahraga',
            'atlet' => 'Atlet',
            'pelatih' => 'Pelatih',
            'atlet_pelatih' => 'Atlet dan Pelatih',
        ];
    }

    public function backdropPathFor(string $dashboard): ?string
    {
        if ($dashboard === 'admin_koni') {
            return $this->backdrop_path;
        }

        $path = $this->dashboard_backdrops[$dashboard] ?? null;

        return is_string($path) && $path !== '' ? $path : null;
    }
}
