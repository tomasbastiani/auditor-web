<?php

namespace App\Providers;

// use Illuminate\Support\Facades\Gate;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        \App\Models\Prospect::class => \App\Policies\ProspectPolicy::class,
        \App\Models\Site::class => \App\Policies\SitePolicy::class,
        \App\Models\Audit::class => \App\Policies\AuditPolicy::class,
        \App\Models\Finding::class => \App\Policies\FindingPolicy::class,
        \App\Models\FindingType::class => \App\Policies\FindingTypePolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerPolicies();

        //
    }
}
