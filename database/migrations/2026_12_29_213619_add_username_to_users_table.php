<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 100)->nullable()->unique()->after('name');
        });

        $users = DB::table('users')->orderBy('id')->get(['id', 'email']);

        foreach ($users as $user) {
            $emailPrefix = Str::before((string) $user->email, '@');
            $baseUsername = Str::of($emailPrefix)
                ->lower()
                ->replaceMatches('/[^a-z0-9_-]+/', '_')
                ->trim('_')
                ->value();

            if ($baseUsername === '') {
                $baseUsername = 'user';
            }

            $username = mb_substr($baseUsername, 0, 100);
            $suffix = 1;

            while (DB::table('users')->where('username', $username)->exists()) {
                $suffixText = '_'.$suffix++;
                $username = mb_substr($baseUsername, 0, 100 - mb_strlen($suffixText)).$suffixText;
            }

            DB::table('users')
                ->where('id', $user->id)
                ->update(['username' => $username]);
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->string('username', 100)->nullable(false)->change();
        });

        $roleTable = config('permission.table_names.roles', 'roles');

        DB::table($roleTable)->insertOrIgnore([
            'name' => 'pengurus',
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
        });

        $roleTable = config('permission.table_names.roles', 'roles');
        $rolePivotTable = config('permission.table_names.model_has_roles', 'model_has_roles');
        $pengurusRoleId = DB::table($roleTable)
            ->where('name', 'pengurus')
            ->where('guard_name', 'web')
            ->value('id');

        if ($pengurusRoleId !== null && ! DB::table($rolePivotTable)->where('role_id', $pengurusRoleId)->exists()) {
            DB::table($roleTable)->where('id', $pengurusRoleId)->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
