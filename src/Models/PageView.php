<?php

namespace Mu7ic\FilamentVisitStats\Models;

use Illuminate\Database\Eloquent\Model;
use Mu7ic\FilamentVisitStats\VisitTracker;

/**
 * Daily view count of one page.
 *
 * @property string $path
 * @property int $views
 */
class PageView extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    public function getTable(): string
    {
        return VisitTracker::table('page_views');
    }

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'views' => 'integer',
        ];
    }
}
