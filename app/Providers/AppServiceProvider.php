<?php

namespace App\Providers;

use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Property;
use App\Models\Unit;
use App\Models\WebsiteSetting;
use App\Observers\ApplicationDocumentObserver;
use App\Observers\ApplicationObserver;
use App\Policies\PropertyPolicy;
use App\Policies\UnitPolicy;
use App\Policies\WebsiteSettingPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
        $this->configureDefaults();
        $this->registerPolicies();
        $this->registerModelObservers();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    protected function registerModelObservers(): void
    {
        Application::observe(ApplicationObserver::class);
        ApplicationDocument::observe(ApplicationDocumentObserver::class);
    }

    protected function registerPolicies(): void
    {
        Gate::policy(Property::class, PropertyPolicy::class);
        Gate::policy(Unit::class, UnitPolicy::class);
        Gate::policy(WebsiteSetting::class, WebsiteSettingPolicy::class);
    }
}
