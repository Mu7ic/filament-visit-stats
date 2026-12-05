<?php

namespace Mu7ic\FilamentVisitStats;

use Illuminate\Support\ServiceProvider;
use Mu7ic\FilamentVisitStats\Commands\PruneVisitorsCommand;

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

        if ($this->app->runningInConsole()) {
            $this->commands([PruneVisitorsCommand::class]);

            $this->publishes([__DIR__.'/../config/visit-stats.php' => $this->app->configPath('visit-stats.php')], 'visit-stats-config');
            $this->publishes([__DIR__.'/../lang' => $this->app->langPath('vendor/visit-stats')], 'visit-stats-translations');
            $this->publishesMigrations([
                __DIR__.'/../database/migrations/create_visit_stats_tables.php.stub' => $this->app->databasePath('migrations/'.date('Y_m_d_His').'_create_visit_stats_tables.php'),
            ], 'visit-stats-migrations');
        }
    }
}
