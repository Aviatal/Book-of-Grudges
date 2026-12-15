<?php

namespace App\Providers;

use App\Models\User;
use App\View\Composers\SidebarComposer;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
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
        View::composer('Layout.master', SidebarComposer::class);

        $this->defineSuperadminAbilities();
    }

    /**
     * Uprawnienia superadmina są nadawane jawnie, jeden po drugim — celowo bez Gate::before,
     * które przepuszczałoby superadmina przez każdą bramkę (także te dotyczące funkcji MG).
     * Nowe uprawnienie = nowy wpis na tej liście.
     */
    private function defineSuperadminAbilities(): void
    {
        foreach (self::SUPERADMIN_ABILITIES as $ability) {
            Gate::define($ability, fn (User $user): bool => $user->isSuperadmin());
        }
    }

    /** @var list<string> */
    public const SUPERADMIN_ABILITIES = [
        'campaigns.view-all',
        'users.manage',
    ];
}
