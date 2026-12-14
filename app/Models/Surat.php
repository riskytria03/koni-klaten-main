<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Surat extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_DIAJUKAN = 'diajukan';

    public const STATUS_REVISI = 'revisi';

    public const STATUS_DITERUSKAN = 'diteruskan_admin';

    public const STATUS_PERLU_REVISI_STAFF = 'perlu_revisi_staff';

    public const STATUS_MENUNGGU_PENYAMPAIAN = 'menunggu_penyampaian';

    public const STATUS_DITERIMA = 'diterima';

    public const STATUS_DITOLAK = 'ditolak';

    protected $fillable = [
        'cabang_olahraga_id',
        'created_by',
        'staff_id',
        'admin_koni_id',
        'decision_by_role',
        'perihal',
        'jenis_surat',
        'nomor_surat',
        'tanggal_surat',
        'ringkasan',
        'body_html',
        'penerima_nama',
        'penerima_alamat',
        'unit_name',
        'unit_address',
        'kop_snapshot',
        'reply_to_surat_id',
        'file_path',
        'file_original_name',
        'staff_attachment_path',
        'staff_attachment_original_name',
        'admin_response_path',
        'admin_response_original_name',
        'status',
        'keputusan_admin',
        'catatan_staff',
        'catatan_admin',
        'diajukan_at',
        'diteruskan_at',
        'diputuskan_at',
        'disampaikan_at',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_surat' => 'date',
            'kop_snapshot' => 'array',
            'diajukan_at' => 'datetime',
            'diteruskan_at' => 'datetime',
            'diputuskan_at' => 'datetime',
            'disampaikan_at' => 'datetime',
        ];
    }

    public function cabangOlahraga(): BelongsTo
    {
        return $this->belongsTo(CabangOlahraga::class, 'cabang_olahraga_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    public function decisionMaker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_koni_id');
    }

    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_surat_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'reply_to_surat_id');
    }

    /**
     * Alias lama dipertahankan untuk kompatibilitas dengan modul sebelumnya.
     */
    public function adminKoni(): BelongsTo
    {
        return $this->decisionMaker();
    }

    public function activities(): HasMany
    {
        return $this->hasMany(SuratActivity::class)->with('actor')->latest();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SuratMessage::class)->with('sender')->oldest();
    }

    public static function statusLabels(): array
    {
        return [
            self::STATUS_DRAFT => 'Draft',
            self::STATUS_DIAJUKAN => 'Menunggu pemeriksaan Staff',
            self::STATUS_REVISI => 'Perlu revisi pembuat surat',
            self::STATUS_DITERUSKAN => 'Menunggu persetujuan Ketua / Sekretaris KONI',
            self::STATUS_PERLU_REVISI_STAFF => 'Keputusan revisi menunggu Staff',
            self::STATUS_MENUNGGU_PENYAMPAIAN => 'Menunggu penyampaian hasil',
            self::STATUS_DITERIMA => 'Diterima',
            self::STATUS_DITOLAK => 'Ditolak',
        ];
    }

    public static function jenisSuratLabels(): array
    {
        return [
            'lpj' => 'Laporan Pertanggungjawaban (LPJ)',
            'proposal_permohonan' => 'Proposal Permohonan',
            'peminjaman' => 'Surat Peminjaman',
            'pemberitahuan' => 'Surat Pemberitahuan',
            'permohonan_izin' => 'Surat Permohonan Izin',
            'balasan' => 'Surat Balasan',
            'permohonan' => 'Permohonan',
            'izin' => 'Izin',
            'rekomendasi' => 'Rekomendasi',
            'lainnya' => 'Lainnya',
        ];
    }
}
