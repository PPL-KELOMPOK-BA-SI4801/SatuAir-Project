<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use App\Models\User;
use App\Policies\CustomerGroupPolicy;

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
        Gate::policy(User::class, CustomerGroupPolicy::class);
        RedirectIfAuthenticated::redirectUsing(function ($request) {
            $user = Auth::user();
            if (!$user) {
                return '/';
            }
            return match ($user->role) {
                'bendahara' => route('bendahara.dashboard'),
                'petugas' => route('petugas.dashboard'),
                default => route('masyarakat.dashboard'),
            };
        });
    }
}
