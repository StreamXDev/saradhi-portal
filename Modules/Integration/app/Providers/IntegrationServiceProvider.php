<?php

namespace Modules\Integration\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Integration\Console\Commands\ProcessIntegrationOutbox;

class IntegrationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            module_path('Integration', 'config/config.php'),
            'integration'
        );

        $this->app->register(RouteServiceProvider::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(
            module_path('Integration', 'database/migrations')
        );

        if ($this->app->runningInConsole()) {
            $this->commands([ProcessIntegrationOutbox::class]);
        }
    }
}
