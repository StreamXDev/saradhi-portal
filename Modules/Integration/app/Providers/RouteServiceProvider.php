<?php

namespace Modules\Integration\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    public function map(): void
    {
        Route::middleware('api')
            ->prefix('api/integration/v1')
            ->name('api.integration.v1.')
            ->group(module_path('Integration', 'routes/api.php'));
    }
}
