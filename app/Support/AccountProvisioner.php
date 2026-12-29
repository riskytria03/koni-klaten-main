<?php

namespace App\Support;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Str;
use RuntimeException;

class AccountProvisioner
{
    /**
     * Buat akun login yang terhubung ke profil.
     *
     * Password awal menggunakan nilai yang diberikan atau konfigurasi default.
     * Nilai default hanya ditujukan untuk lingkungan demo.
     */
    public static function create(
        string $name,
        ?string $email,
        string $role,
        ?int $cabangOlahragaId = null,
        bool $active = true,
        ?string $initialPassword = null,
        ?string $username = null,
    ): User {
        $password = $initialPassword ?? config("account_defaults.passwords.{$role}");

        if (! is_string($password) || mb_strlen($password) < 8) {
            throw new RuntimeException("Password awal untuk role {$role} belum dikonfigurasi dengan benar.");
        }

        if ($username === null) {
            $usernameSource = $email !== null ? Str::before($email, '@') : $name;
            $username = Str::slug($usernameSource, '_');
            $username = mb_substr($username !== '' ? $username : Str::slug($name, '_'), 0, 90);
            $baseUsername = $username !== '' ? $username : 'user';
            $username = $baseUsername;
            $suffix = 1;

            while (User::query()->where('username', $username)->exists()) {
                $suffixText = '_'.$suffix++;
                $username = mb_substr($baseUsername, 0, 100 - mb_strlen($suffixText)).$suffixText;
            }
        } else {
            $username = mb_strtolower(trim($username));
        }

        $user = User::create([
            'name' => trim($name),
            'username' => $username,
            'email' => $email !== null && trim($email) !== '' ? mb_strtolower(trim($email)) : null,
            'password' => $password,
            'must_change_password' => true,
            'password_changed_at' => null,
            'cabang_olahraga_id' => in_array($role, ['admin_cabor', 'pengurus'], true) ? $cabangOlahragaId : null,
            'is_active' => $active,
        ]);

        $user->syncRoles([$role]);

        app(AuditLogger::class)->recordCustom(
            'role_assigned',
            $user,
            [],
            ['roles' => [$role]],
        );

        return $user;
    }
}
