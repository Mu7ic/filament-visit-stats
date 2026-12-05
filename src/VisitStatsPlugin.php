<?php

namespace Mu7ic\FilamentVisitStats;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Filament\Widgets\Widget;
use Mu7ic\FilamentVisitStats\Widgets\TopPages;
use Mu7ic\FilamentVisitStats\Widgets\VisitsChart;
use Mu7ic\FilamentVisitStats\Widgets\VisitSources;
use Mu7ic\FilamentVisitStats\Widgets\VisitStatsOverview;

/**
 * Adds the visit statistics widgets to a panel's dashboard.
 */
final class VisitStatsPlugin implements Plugin
{
    public static function make(): self
    {
        return new self;
    }

    public function getId(): string
    {
        return 'visit-stats';
    }

    public function register(Panel $panel): void
    {
        $panel->widgets(self::widgets());
    }

    public function boot(Panel $panel): void {}

    /**
     * @return list<class-string<Widget>>
     */
    public static function widgets(): array
    {
        return [VisitStatsOverview::class, VisitsChart::class, TopPages::class, VisitSources::class];
    }
}
