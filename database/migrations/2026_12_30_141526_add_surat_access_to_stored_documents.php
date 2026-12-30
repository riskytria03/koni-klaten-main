<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('stored_documents', function (Blueprint $table) {
            Schema::table('stored_documents', function (Blueprint $table): void {
                $table->boolean('is_surat_archive')->default(false);
                $table->foreignId('surat_id')->nullable()->constrained('surats')->nullOnDelete();
                $table->foreignId('surat_cabor_id')->nullable()->constrained('cabang_olahraga')->nullOnDelete();
                $table->foreignId('surat_creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('surat_status')->nullable();
                $table->string('surat_file_type')->nullable();
            });
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stored_documents', function (Blueprint $table) {
            Schema::table('stored_documents', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('surat_id');
                $table->dropConstrainedForeignId('surat_cabor_id');
                $table->dropConstrainedForeignId('surat_creator_id');
                $table->dropColumn(['is_surat_archive', 'surat_status', 'surat_file_type']);
            });
        });
    }
};
