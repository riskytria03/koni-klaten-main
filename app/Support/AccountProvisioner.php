<?php

namespace App\Support;

use App\Models\User;
use App\Support\Audit\AuditLogger;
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
        string $email,
        string $role,
        ?int $cabangOlahragaId = null,
        bool $active = true,
        ?string $initialPassword = null,
    ): User {
        $password = $initialPassword ?? config("account_defaults.passwords.{$role}");

        if (! is_string($password) || mb_strlen($password) < 8) {
            throw new RuntimeException("Password awal untuk role {$role} belum dikonfigurasi dengan benar.");
        }

        $user = User::create([
            'name' => trim($name),
            'email' => mb_strtolower(trim($email)),
            'password' => $password,
            'must_change_password' => true,
            'password_changed_at' => null,
            'cabang_olahraga_id' => $role === 'admin_cabor' ? $cabangOlahragaId : null,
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
