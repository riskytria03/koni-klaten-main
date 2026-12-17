<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class InformasiBeranda extends Model
{
    public const TYPE_JADWAL_LATIHAN = 'jadwal_latihan';

    public const TYPE_PEMINJAMAN_TEMPAT = 'peminjaman_tempat';

    public const HARI_OPTIONS = [
        'senin' => 'Senin',
        'selasa' => 'Selasa',
        'rabu' => 'Rabu',
        'kamis' => 'Kamis',
        'jumat' => 'Jumat',
        'sabtu' => 'Sabtu',
        'minggu' => 'Minggu',
    ];

    protected $fillable = [
        'created_by',
        'updated_by',
        'jenis',
        'judul',
        'lokasi',
        'hari_latihan',
        'tanggal_mulai',
        'tanggal_selesai',
        'waktu_mulai',
        'waktu_selesai',
        'deskripsi',
        'is_published',
    ];

    protected function casts(): array
    {
        return [
            'hari_latihan' => 'array',
            'tanggal_mulai' => 'date',
            'tanggal_selesai' => 'date',
            'is_published' => 'boolean',
        ];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }
}
