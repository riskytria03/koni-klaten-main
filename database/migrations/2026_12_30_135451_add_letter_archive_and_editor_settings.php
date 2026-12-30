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
        Schema::table('profil_koni', function (Blueprint $table): void {
            $table->boolean('letter_editor_enabled')->default(false);
        });

        Schema::table('surats', function (Blueprint $table): void {
            $table->boolean('in_document_archive')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('surats', function (Blueprint $table): void {
            $table->dropColumn('in_document_archive');
        });

        Schema::table('profil_koni', function (Blueprint $table): void {
            $table->dropColumn('letter_editor_enabled');
        });
    }
};
