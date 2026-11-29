<?php

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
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
        $this->configureActions();
        $this->configureAuthentication();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
    }

    /**
     * Authenticate only active system users.
     */
    private function configureAuthentication(): void
    {
        Fortify::authenticateUsing(function (Request $request): ?User {
            $request->merge(['remember' => false]);

            $identifier = $request->input(Fortify::username());

            if (! is_string($identifier)) {
                return null;
            }

            $user = User::findForLogin($identifier);

            if (
                ! $user
                || ! $user->is_active
                || ! Hash::check(
                    (string) $request->input('password'),
                    $user->password
                )
            ) {
                return null;
            }

            return $user;
        });
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn () => view('pages::auth.login'));
        Fortify::resetPasswordView(fn () => view('pages::auth.reset-password'));
        Fortify::requestPasswordResetLinkView(fn () => view('pages::auth.forgot-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $input = $request->input(Fortify::username());

            $identifier = is_string($input)
                ? Str::lower(trim($input))
                : '';

            $user = User::findForLogin($identifier);

            $key = $user
                ? 'user:'.$user->getKey()
                : 'identifier:'.hash('sha256', $identifier);

            return [
                Limit::perMinute(5)->by($key.'|'.$request->ip()),
                Limit::perMinute(60)->by('login-ip:'.$request->ip()),
            ];
        });

    }
}
