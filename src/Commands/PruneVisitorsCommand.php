<?php

namespace Mu7ic\FilamentVisitStats\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Mu7ic\FilamentVisitStats\VisitTracker;

class PruneVisitorsCommand extends Command
{
    protected $signature = 'visit-stats:prune';

    protected $description = 'Delete anonymous visitor hashes older than visit-stats.keep_visitor_days';

    public function handle(): int
    {
        $days = config('visit-stats.keep_visitor_days');
        $before = VisitTracker::today()->subDays(is_numeric($days) ? (int) $days : 90)->toDateString();

        $deleted = DB::table(VisitTracker::table('visitors'))->where('date', '<', $before)->delete();

        $this->info("Deleted {$deleted} visitor hashes from before {$before}.");

        return self::SUCCESS;
    }
}
