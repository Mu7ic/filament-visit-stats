<?php

namespace Mu7ic\FilamentVisitStats\Widgets;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Mu7ic\FilamentVisitStats\Models\PageView;
use Mu7ic\FilamentVisitStats\VisitTracker;

/**
 * The ten most viewed pages of the last 30 days.
 */
class TopPages extends TableWidget
{
    protected static ?int $sort = -2;

    protected int|string|array $columnSpan = 1;

    protected ?string $pollingInterval = null;

    public function table(Table $table): Table
    {
        $from = VisitTracker::today()->subDays(VisitsChart::DAYS - 1)->toDateString();

        return $table
            ->heading(VisitStatsOverview::translate('top_pages.heading', ['days' => VisitsChart::DAYS]))
            ->query(
                PageView::query()
                    ->selectRaw('MIN(id) as id, path, SUM(views) as total_views')
                    ->where('date', '>=', $from)
                    ->groupBy('path')
                    ->orderByDesc('total_views')
                    ->limit(10)
            )
            ->columns([
                TextColumn::make('path')
                    ->label(VisitStatsOverview::translate('top_pages.page'))
                    ->url(fn (PageView $record): string => url($record->path), shouldOpenInNewTab: true)
                    ->limit(45),

                TextColumn::make('total_views')
                    ->label(VisitStatsOverview::translate('top_pages.views'))
                    ->numeric()
                    ->alignEnd(),
            ])
            ->paginated(false)
            // The rows are grouped; sorting by the key would break the GROUP BY.
            ->defaultKeySort(false)
            ->emptyStateHeading(VisitStatsOverview::translate('top_pages.empty_heading'))
            ->emptyStateDescription(VisitStatsOverview::translate('top_pages.empty_description'))
            ->emptyStateIcon('heroicon-o-chart-bar');
    }
}
