<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfilKoni extends Model
{
    protected $table = 'profil_koni';

    protected $fillable = [
        'nama_organisasi',
        'nama_singkat',
        'tagline',
        'deskripsi',
        'sejarah',
        'visi',
        'misi',
        'alamat',
        'telepon',
        'email',
        'website',
        'instagram',
        'whatsapp',
        'tiktok',
        'facebook',
        'youtube',
        'logo_path',
        'letter_editor_enabled',
        'updated_by',
    ];

    protected function casts(): array
    {
        return ['letter_editor_enabled' => 'boolean'];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function current(): self
    {
        return static::query()->first() ?? static::query()->create([
            'nama_organisasi' => 'Komite Olahraga Nasional Indonesia Kabupaten Klaten',
            'nama_singkat' => 'KONI Klaten',
            'tagline' => 'Bersama membangun prestasi olahraga Kabupaten Klaten.',
        ]);
    }
}
