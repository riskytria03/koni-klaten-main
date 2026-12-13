<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_change_requests', function (Blueprint $table) {
            $table->id();

            // Profil yang diajukan: atlet atau pelatih.
            $table->string('entity_type', 20);
            $table->unsignedBigInteger('entity_id');

            // Pengguna yang mengirim pengajuan.
            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();

            // Data baru dan path dokumen pengajuan.
            $table->json('submitted_data');

            // pending, approved, rejected.
            $table->string('status', 20)
                ->default('pending')
                ->index();

            // Admin yang memeriksa.
            $table->foreignId('reviewed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('reviewed_at')->nullable();

            $table->text('review_notes')->nullable();

            $table->timestamps();

            $table->index(
                ['entity_type', 'entity_id', 'status'],
                'profile_change_entity_status_idx'
            );

            $table->index(
                ['status', 'created_at'],
                'profile_change_queue_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_change_requests');
    }
};
