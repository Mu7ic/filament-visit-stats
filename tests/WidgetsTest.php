<?php

namespace Mu7ic\FilamentVisitStats\Tests;

use Filament\Facades\Filament;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Mu7ic\FilamentVisitStats\VisitStatsPlugin;
use Mu7ic\FilamentVisitStats\VisitTracker;
use Mu7ic\FilamentVisitStats\Widgets\TopPages;
use Mu7ic\FilamentVisitStats\Widgets\VisitsChart;
use Mu7ic\FilamentVisitStats\Widgets\VisitSources;
use Mu7ic\FilamentVisitStats\Widgets\VisitStatsOverview;

class WidgetsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $today = VisitTracker::today();

        DB::table(VisitTracker::table('page_views'))->insert([
            ['date' => $today->toDateString(), 'path' => '/blog/popular', 'views' => 7],
            ['date' => $today->subDays(3)->toDateString(), 'path' => '/blog/popular', 'views' => 5],
            ['date' => $today->subDays(10)->toDateString(), 'path' => '/about', 'views' => 2],
            ['date' => $today->subDays(40)->toDateString(), 'path' => '/old', 'views' => 50],
        ]);
        DB::table(VisitTracker::table('sources'))->insert([
            ['date' => $today->toDateString(), 'source' => 'Yandex', 'views' => 4],
            ['date' => $today->subDays(40)->toDateString(), 'source' => 'Old forum', 'views' => 9],
        ]);
        DB::table(VisitTracker::table('visitors'))->insert([
            ['date' => $today->toDateString(), 'visitor_hash' => str_repeat('a', 64)],
            ['date' => $today->toDateString(), 'visitor_hash' => str_repeat('b', 64)],
            ['date' => $today->subDays(10)->toDateString(), 'visitor_hash' => str_repeat('c', 64)],
        ]);
    }

    public function test_the_plugin_adds_the_widgets_to_the_panel(): void
    {
        $widgets = Filament::getPanel('admin')?->getWidgets() ?? [];

        foreach (VisitStatsPlugin::widgets() as $widget) {
            $this->assertContains($widget, $widgets);
        }
    }

    public function test_the_overview_counts_visitors_and_views_per_period(): void
    {
        App::setLocale('en');

        Livewire::test(VisitStatsOverview::class)
            ->assertSee('Traffic')
            ->assertSee('2 visitors')
            ->assertSee('7 page views')
            ->assertSee('12 page views')
            ->assertSee('3 visitors')
            ->assertSee('14 page views');
    }

    public function test_the_chart_has_one_point_per_day_and_today_last(): void
    {
        Livewire::test(VisitsChart::class)->assertOk();
        $data = (new VisitsChart)->getData();

        $this->assertCount(VisitsChart::DAYS, $data['labels']);
        $this->assertSame(VisitTracker::today()->format('d.m'), $data['labels'][VisitsChart::DAYS - 1]);
        $this->assertSame(2, $data['datasets'][0]['data'][VisitsChart::DAYS - 1]);
        $this->assertSame(7, $data['datasets'][1]['data'][VisitsChart::DAYS - 1]);
    }

    public function test_top_pages_and_sources_cover_the_last_30_days_only(): void
    {
        App::setLocale('ru');

        Livewire::test(TopPages::class)
            ->assertSee('Популярные страницы за 30 дней')
            ->assertSee('/blog/popular')
            ->assertSee('12')
            ->assertSee('/about')
            ->assertDontSee('/old');

        Livewire::test(VisitSources::class)
            ->assertSee('Yandex')
            ->assertDontSee('Old forum');
    }
}
