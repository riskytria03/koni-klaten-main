<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoredDocument extends Model
{
    public const PREVIEWABLE_MIME_TYPES = ['application/pdf', 'image/jpeg', 'image/png'];

    protected $fillable = [
        'folder_id',
        'uploaded_by',
        'original_name',
        'description',
        'file_path',
        'mime_type',
        'file_size',
        'is_surat_archive',
        'surat_id',
        'surat_cabor_id',
        'surat_creator_id',
        'surat_status',
        'surat_file_type',
    ];

    public function surat(): BelongsTo
    {
        return $this->belongsTo(Surat::class);
    }

    public function scopeVisibleFor(Builder $query, User $user, string $prefix): void
    {
        $query->where(function (Builder $query) use ($user, $prefix): void {
            $query->where('is_surat_archive', false)
                ->orWhere(function (Builder $archive) use ($user, $prefix): void {
                    $archive->where('is_surat_archive', true)
                        ->where(function (Builder $visible) use ($user, $prefix): void {
                            $visible->whereHas('surat', function (Builder $surat) use ($user, $prefix): void {
                                $surat->visibleFor($user, $prefix);
                                if ($prefix === 'cabor') {
                                    $surat->where(function (Builder $q): void {
                                        $q->whereNotIn('stored_documents.surat_file_type', ['staff', 'balasan'])
                                            ->orWhereIn('status', [Surat::STATUS_REVISI, Surat::STATUS_DITERIMA, Surat::STATUS_DITOLAK]);
                                    });
                                }
                            })->orWhere(function (Builder $deleted) use ($user, $prefix): void {
                                $deleted->whereNull('surat_id');
                                Surat::applyVisibility($deleted, $user, $prefix, 'surat_cabor_id', 'surat_status', 'surat_creator_id');
                                if ($prefix === 'cabor') {
                                    $deleted->where(function (Builder $q): void {
                                        $q->whereNotIn('surat_file_type', ['staff', 'balasan'])
                                            ->orWhereIn('surat_status', [Surat::STATUS_REVISI, Surat::STATUS_DITERIMA, Surat::STATUS_DITOLAK]);
                                    });
                                }
                            });
                        });
                });
        });
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(DocumentFolder::class, 'folder_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
