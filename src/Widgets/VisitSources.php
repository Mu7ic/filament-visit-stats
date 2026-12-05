<?php

namespace Mu7ic\FilamentVisitStats\Widgets;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Mu7ic\FilamentVisitStats\Models\VisitSource;
use Mu7ic\FilamentVisitStats\VisitTracker;

/**
 * Where visitors came from in the last 30 days: search engines, sites and direct visits.
 */
class VisitSources extends TableWidget
{
    protected static ?int $sort = -1;

    protected int|string|array $columnSpan = 1;

    protected ?string $pollingInterval = null;

    public function table(Table $table): Table
    {
        $from = VisitTracker::today()->subDays(VisitsChart::DAYS - 1)->toDateString();

        return $table
            ->heading(VisitStatsOverview::translate('sources.heading', ['days' => VisitsChart::DAYS]))
            ->query(
                VisitSource::query()
                    ->selectRaw('MIN(id) as id, source, SUM(views) as total_views')
                    ->where('date', '>=', $from)
                    ->groupBy('source')
                    ->orderByDesc('total_views')
                    ->limit(10)
            )
            ->columns([
                TextColumn::make('source')
                    ->label(VisitStatsOverview::translate('sources.source'))
                    ->badge()
                    ->color('gray'),

                TextColumn::make('total_views')
                    ->label(VisitStatsOverview::translate('sources.views'))
                    ->numeric()
                    ->alignEnd(),
            ])
            ->paginated(false)
            // The rows are grouped; sorting by the key would break the GROUP BY.
            ->defaultKeySort(false)
            ->emptyStateHeading(VisitStatsOverview::translate('sources.empty_heading'))
            ->emptyStateDescription(VisitStatsOverview::translate('sources.empty_description'))
            ->emptyStateIcon('heroicon-o-arrow-trending-up');
    }
}
