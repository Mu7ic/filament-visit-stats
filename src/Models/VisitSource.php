<?php

namespace Mu7ic\FilamentVisitStats\Models;

use Illuminate\Database\Eloquent\Model;
use Mu7ic\FilamentVisitStats\VisitTracker;

/**
 * Daily count of views that arrived from one source: a search engine, a site, or a direct visit.
 *
 * @property string $source
 * @property int $views
 */
class VisitSource extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    public function getTable(): string
    {
        return VisitTracker::table('sources');
    }

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'views' => 'integer',
        ];
    }
}
