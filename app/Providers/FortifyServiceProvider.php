<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Models\Atlet;
use App\Models\User;
use App\Support\AccountProvisioner;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        /**
         * Autentikasi pengguna dan pemeriksaan status akun.
         */
        Fortify::authenticateUsing(function (Request $request) {

            $usernameField = Fortify::username();
            $identifier = trim((string) $request->input($usernameField));
            $password = (string) $request->input('password');

            if ($identifier === '' || $password === '') {
                return null;
            }

            // 1. Cari akun atlet berdasarkan NIK.
            $atlet = Atlet::query()
                ->where('nik', $identifier)
                ->first();

            $user = $atlet?->user;

            if ($atlet && ! $user && $atlet->status === 'aktif'
                && preg_match('/^[0-9]{16}$/', $identifier) === 1
                && $atlet->tanggal_lahir
                && is_string($atlet->email)
                && filter_var($atlet->email, FILTER_VALIDATE_EMAIL)
                && hash_equals($atlet->tanggal_lahir->format('dmY'), $password)) {
                $user = DB::transaction(function () use ($atlet, $identifier, $password) {
                    $profile = Atlet::query()->lockForUpdate()->findOrFail($atlet->id);

                    if ($profile->user_id) {
                        return $profile->user;
                    }

                    if ($profile->status !== 'aktif' || $profile->nik !== $identifier
                        || ! $profile->tanggal_lahir || ! $profile->email
                        || ! hash_equals($profile->tanggal_lahir->format('dmY'), $password)) {
                        return null;
                    }

                    if (User::query()->where('email', mb_strtolower(trim($profile->email)))->exists()) {
                        throw ValidationException::withMessages([
                            Fortify::username() => 'Akun atlet belum siap. Hubungi administrator untuk memeriksa data akun.',
                        ]);
                    }

                    $user = AccountProvisioner::create(
                        $profile->nama_lengkap,
                        $profile->email,
                        'atlet',
                        null,
                        true,
                        $profile->tanggal_lahir->format('dmY'),
                    );
                    $profile->user()->associate($user);
                    $profile->save();

                    return $user;
                });
            }

            // 2. Cari username terlebih dahulu, lalu izinkan email lama selama transisi.
            if (! $user) {
                $user = User::query()
                    ->where('username', mb_strtolower($identifier))
                    ->first();
            }

            if (! $user) {
                $user = User::query()
                    ->where('email', mb_strtolower($identifier))
                    ->first();
            }

            // Atlet yang sudah memiliki NIK harus tetap login menggunakan NIK.
            if ($user && $user->hasRole('atlet')) {
                $existingNik = Atlet::query()
                    ->where('user_id', $user->id)
                    ->value('nik');

                if (! empty($existingNik) && $identifier !== $existingNik) {
                    return null;
                }
            }

            // 3. Pastikan akun ditemukan dan password benar.
            if (
                ! $user ||
                ! Hash::check($password, $user->password)
            ) {
                return null;
            }

            // 4. Pastikan akun aktif.
            if (! $user->is_active) {
                throw ValidationException::withMessages([
                    $usernameField => 'Akun Anda telah dinonaktifkan. Silakan hubungi Administrator KONI.',
                ]);
            }

            return $user;
        });

        Fortify::loginView(function () {
            return view('auth.login');
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('passkeys', function (Request $request) {
            $credentialId = $request->input('credential.id');

            return Limit::perMinute(10)->by(
                ($credentialId ?: $request->session()->getId()).'|'.$request->ip()
            );
        });
    }
}
