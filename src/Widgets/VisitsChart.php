<?php

namespace Mu7ic\FilamentVisitStats\Widgets;

use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\DB;
use Mu7ic\FilamentVisitStats\VisitTracker;

/**
 * Visitors and page views per day for the last 30 days.
 */
class VisitsChart extends ChartWidget
{
    public const DAYS = 30;

    protected static ?int $sort = -3;

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '260px';

    public function getHeading(): string
    {
        return VisitStatsOverview::translate('chart.heading');
    }

    public function getDescription(): string
    {
        return VisitStatsOverview::translate('chart.description', ['days' => self::DAYS]);
    }

    /**
     * @return array{datasets: list<array{label: string, data: list<int>, borderColor: string, backgroundColor: string, fill: bool, pointRadius: int, borderWidth: int}>, labels: list<string>}
     */
    public function getData(): array
    {
        $start = VisitTracker::today()->subDays(self::DAYS - 1);
        $from = $start->toDateString();

        $visitors = DB::table(VisitTracker::table('visitors'))->where('date', '>=', $from)
            ->selectRaw('date, COUNT(*) as total')->groupBy('date')->pluck('total', 'date');
        $views = DB::table(VisitTracker::table('page_views'))->where('date', '>=', $from)
            ->selectRaw('date, SUM(views) as total')->groupBy('date')->pluck('total', 'date');

        $labels = [];
        $visitorData = [];
        $viewData = [];

        for ($offset = 0; $offset < self::DAYS; $offset++) {
            $day = $start->addDays($offset)->toDateString();
            $labels[] = $start->addDays($offset)->format('d.m');
            $visitorData[] = self::count($visitors[$day] ?? 0);
            $viewData[] = self::count($views[$day] ?? 0);
        }

        return [
            'datasets' => [
                [
                    'label' => VisitStatsOverview::translate('chart.visitors'),
                    'data' => $visitorData,
                    'borderColor' => '#f59e0b',
                    'backgroundColor' => 'rgba(245, 158, 11, 0.1)',
                    'fill' => true,
                    'pointRadius' => 2,
                    'borderWidth' => 2,
                ],
                [
                    'label' => VisitStatsOverview::translate('chart.views'),
                    'data' => $viewData,
                    'borderColor' => '#8b5cf6',
                    'backgroundColor' => 'rgba(139, 92, 246, 0.05)',
                    'fill' => false,
                    'pointRadius' => 2,
                    'borderWidth' => 2,
                ],
            ],
            'labels' => $labels,
        ];
    }

    private static function count(mixed $total): int
    {
        return is_numeric($total) ? (int) $total : 0;
    }

    protected function getType(): string
    {
        return 'line';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getOptions(): array
    {
        return [
            'plugins' => ['legend' => ['display' => true]],
            'scales' => [
                'x' => ['ticks' => ['maxTicksLimit' => 10, 'maxRotation' => 0]],
                'y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]],
            ],
        ];
    }
}
