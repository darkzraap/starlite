<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Roles;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Paginator::defaultView('partials.pagination');

        // Super Admin lolos semua pengecekan permission (termasuk middleware permission:).
        Gate::before(fn (User $user) => $user->hasRole(Roles::SUPER_ADMIN) ? true : null);
    }
}
