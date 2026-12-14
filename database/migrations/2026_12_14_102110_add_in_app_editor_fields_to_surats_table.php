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
        Schema::table('surats', function (Blueprint $table) {
            $table->longText('body_html')->nullable();
            $table->string('penerima_nama', 180)->nullable();
            $table->text('penerima_alamat')->nullable();
            $table->string('unit_name', 180)->nullable();
            $table->text('unit_address')->nullable();
            $table->json('kop_snapshot')->nullable();
            $table->foreignId('reply_to_surat_id')->nullable()->constrained('surats')->nullOnDelete();
            $table->string('file_path')->nullable()->change();
            $table->string('file_original_name')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('surats', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reply_to_surat_id');
            $table->dropColumn([
                'body_html',
                'penerima_nama',
                'penerima_alamat',
                'unit_name',
                'unit_address',
                'kop_snapshot',
            ]);
        });
    }
};
