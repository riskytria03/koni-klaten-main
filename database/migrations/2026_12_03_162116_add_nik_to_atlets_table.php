<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('atlets', function (Blueprint $table) {
            $table->string('nik', 16)
                ->nullable()
                ->unique()
                ->after('nama_lengkap');
        });
    }

    public function down(): void
    {
        Schema::table('atlets', function (Blueprint $table) {
            $table->dropUnique(['nik']);
            $table->dropColumn('nik');
        });
    }
};
