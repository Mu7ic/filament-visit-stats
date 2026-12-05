<?php

namespace Mu7ic\FilamentVisitStats\Tests;

use Filament\Panel;
use Filament\PanelProvider;
use Mu7ic\FilamentVisitStats\VisitStatsPlugin;

class TestPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel->default()->id('admin')->path('admin')->plugin(VisitStatsPlugin::make());
    }
}
