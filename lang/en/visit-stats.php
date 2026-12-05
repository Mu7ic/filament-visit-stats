<?php

return [
    'direct' => 'Direct',
    'overview' => [
        'heading' => 'Traffic',
        'description' => 'A visitor is counted once a day; a period adds up the days. Bots are not counted.',
        'today' => 'Today',
        'last_7_days' => 'Last 7 days',
        'last_30_days' => 'Last 30 days',
        'visitors' => ':count visitors',
        'views' => ':count page views',
    ],
    'chart' => [
        'heading' => 'Traffic by day',
        'description' => 'The last :days days, including today',
        'visitors' => 'Visitors',
        'views' => 'Page views',
    ],
    'top_pages' => [
        'heading' => 'Top pages, last :days days',
        'page' => 'Page',
        'views' => 'Views',
        'empty_heading' => 'No page views yet',
        'empty_description' => 'Data appears once people start opening the site.',
    ],
    'sources' => [
        'heading' => 'Traffic sources, last :days days',
        'source' => 'Source',
        'views' => 'Visits',
        'empty_heading' => 'No visits yet',
        'empty_description' => 'Search engines, sites and direct visits will appear here.',
    ],
];
