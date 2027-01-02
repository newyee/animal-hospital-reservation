<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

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
        // 飼い主向けの API を使えるか。routes/api.php の can:act-as-owner で確かめる
        Gate::define('act-as-owner', fn (User $user) => $user->role === UserRole::Owner);
        // スタッフ向けの API（/api/admin）を使えるか
        Gate::define('act-as-staff', fn (User $user) => $user->role === UserRole::Staff);
    }
}
