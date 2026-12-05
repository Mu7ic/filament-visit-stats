<?php

namespace Mu7ic\FilamentVisitStats\Widgets;

use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;
use Mu7ic\FilamentVisitStats\VisitTracker;

/**
 * Visitors and page views for today, the last 7 and the last 30 days.
 */
class VisitStatsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = -4;

    protected ?string $pollingInterval = null;

    protected int|array|null $columns = ['default' => 1, 'sm' => 3];

    protected function getHeading(): ?string
    {
        return self::translate('overview.heading');
    }

    protected function getDescription(): ?string
    {
        return self::translate('overview.description');
    }

    protected function getStats(): array
    {
        $today = VisitTracker::today();

        return [
            $this->periodStat(self::translate('overview.today'), $today),
            $this->periodStat(self::translate('overview.last_7_days'), $today->subDays(6)),
            $this->periodStat(self::translate('overview.last_30_days'), $today->subDays(29)),
        ];
    }

    private function periodStat(string $label, CarbonImmutable $from): Stat
    {
        $visitors = DB::table(VisitTracker::table('visitors'))->where('date', '>=', $from->toDateString())->count();
        $views = (int) DB::table(VisitTracker::table('page_views'))->where('date', '>=', $from->toDateString())->sum('views');

        return Stat::make($label, self::translate('overview.visitors', ['count' => number_format($visitors, 0, ',', ' ')]))
            ->description(self::translate('overview.views', ['count' => number_format($views, 0, ',', ' ')]))
            ->icon('heroicon-o-users');
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    public static function translate(string $key, array $replace = []): string
    {
        $text = __('visit-stats::visit-stats.'.$key, $replace);

        return is_string($text) ? $text : $key;
    }
}
