<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Fortify;
use App\Models\User;
use App\Models\Atlet;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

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
                ->whereNotNull('user_id')
                ->first();

            $user = $atlet?->user;

            // 2. Jika bukan NIK atlet, cari menggunakan email.
            if (!$user) {
                $user = User::query()
                    ->where('email', mb_strtolower($identifier))
                    ->first();

                // Atlet yang sudah memiliki NIK harus login menggunakan NIK.
                // Atlet lama tanpa NIK masih boleh login menggunakan email
                // selama masa transisi pendataan.
                if ($user && $user->hasRole('atlet')) {
                    $existingNik = Atlet::query()
                        ->where('user_id', $user->id)
                        ->value('nik');

                    if (!empty($existingNik)) {
                        return null;
                    }
                }
            }

            // 3. Pastikan akun ditemukan dan password benar.
            if (
                !$user ||
                !Hash::check($password, $user->password)
            ) {
                return null;
            }

            // 4. Pastikan akun aktif.
            if (!$user->is_active) {
                throw ValidationException::withMessages([
                    $usernameField =>
                        'Akun Anda telah dinonaktifkan. Silakan hubungi Administrator KONI.',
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
