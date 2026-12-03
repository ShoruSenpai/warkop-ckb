<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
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
        Sanctum::authenticateAccessTokensUsing(function (PersonalAccessToken $accessToken, bool $isValid): bool {
            if ($isValid) {
                return true;
            }

            $tokenable = $accessToken->tokenable;

            if (!$tokenable instanceof User || $tokenable->role !== 'cashier') {
                return false;
            }

            return !$accessToken->expires_at || !$accessToken->expires_at->isPast();
        });
    }
}
