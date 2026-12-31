<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('surat_messages', function (Blueprint $table): void {
            $table->timestamp('read_at')->nullable()->after('attachment_original_name');
            $table->timestamp('edited_at')->nullable()->after('read_at');
            $table->softDeletes();
            $table->index(['recipient_id', 'read_at'], 'surat_messages_recipient_read_idx');
        });
    }

    public function down(): void
    {
        Schema::table('surat_messages', function (Blueprint $table): void {
            $table->dropIndex('surat_messages_recipient_read_idx');
            $table->dropSoftDeletes();
            $table->dropColumn(['read_at', 'edited_at']);
        });
    }
};
