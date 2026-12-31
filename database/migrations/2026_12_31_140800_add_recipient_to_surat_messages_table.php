<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('surat_messages', function (Blueprint $table): void {
            $table->foreignId('recipient_id')->nullable()->after('sender_id')->constrained('users')->nullOnDelete();
            $table->index(['recipient_id', 'created_at'], 'surat_messages_recipient_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('surat_messages', function (Blueprint $table): void {
            $table->dropForeign(['recipient_id']);
            $table->dropIndex('surat_messages_recipient_created_idx');
            $table->dropColumn('recipient_id');
        });
    }
};
