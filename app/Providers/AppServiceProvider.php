<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\User;
use App\Policies\RecordAccess;
use App\Support\Setup;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Setup::class); // one per request, so stages and fields are read once
    }

    public function boot(): void
    {
        // Outside production, forgetting to eager load a relation is an error instead of a slow page.
        Model::preventLazyLoading(! $this->app->isProduction());

        // May the user see this company, contact, deal, activity or quote?
        Gate::define('access', [RecordAccess::class, 'check']);

        // What a role may do, regardless of the record.
        Gate::define('manage-users', fn (User $user) => $user->role === Role::Admin);
        Gate::define('customize', fn (User $user) => $user->role === Role::Admin);
        Gate::define('view-team', fn (User $user) => $user->role !== Role::Rep);
    }
}
