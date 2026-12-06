<?php

namespace Mu7ic\FilamentVisitStats;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Mu7ic\FilamentVisitStats\Commands\PruneVisitorsCommand;
use Mu7ic\FilamentVisitStats\Http\Controllers\ConfirmViewController;
use Mu7ic\FilamentVisitStats\Http\Controllers\ScriptController;

class VisitStatsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/visit-stats.php', 'visit-stats');
        $this->app->singleton(VisitTracker::class);
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'visit-stats');
        $this->registerScriptRoutes();

        // Error pages define $exception, and an error is not a page view.
        Blade::directive('visitStats', fn (): string => '<?php echo app(\\'.VisitTracker::class.'::class)->scriptTag(request(), isset($exception)); ?>');

        if ($this->app->runningInConsole()) {
            $this->commands([PruneVisitorsCommand::class]);

            $this->publishes([__DIR__.'/../config/visit-stats.php' => $this->app->configPath('visit-stats.php')], 'visit-stats-config');
            $this->publishes([__DIR__.'/../lang' => $this->app->langPath('vendor/visit-stats')], 'visit-stats-translations');
            $this->publishesMigrations([
                __DIR__.'/../database/migrations/create_visit_stats_tables.php.stub' => $this->app->databasePath('migrations/'.date('Y_m_d_His').'_create_visit_stats_tables.php'),
            ], 'visit-stats-migrations');
        }
    }

    /**
     * The routes of script mode. They sit outside the web group on purpose: no session is started
     * and no cookie is set, and the signed token replaces CSRF protection.
     */
    private function registerScriptRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        $prefix = config('visit-stats.script.prefix');

        Route::prefix(is_string($prefix) && $prefix !== '' ? $prefix : 'visit-stats')->group(function (): void {
            Route::get('script.js', ScriptController::class)->name('visit-stats.script');
            Route::post('view', ConfirmViewController::class)->middleware('throttle:60,1')->name('visit-stats.view');
        });
    }
}
