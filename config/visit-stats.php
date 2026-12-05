<?php

return [

    /*
     * Days are counted in this time zone. Null uses the application time zone.
     */
    'timezone' => env('VISIT_STATS_TIMEZONE'),

    /*
     * Anonymous visitor hashes are only needed to count unique visitors per day. The
     * visit-stats:prune command deletes those older than this many days; page and source
     * totals are kept.
     */
    'keep_visitor_days' => 90,

    /*
     * Table names, in case the defaults clash with tables the application already has.
     */
    'tables' => [
        'page_views' => 'visit_stats_page_views',
        'sources' => 'visit_stats_sources',
        'visitors' => 'visit_stats_visitors',
    ],

    /*
     * Requests that are never counted, as Str::is() patterns of route names and paths.
     * Filament panels and Livewire requests are always skipped.
     */
    'ignored_routes' => [],

    'ignored_paths' => [],

    /*
     * Referrer hosts shown under a readable name. A host matches when it contains the key.
     * Other referrers are shown by host.
     */
    'known_sources' => [
        'yandex.' => 'Yandex',
        'ya.ru' => 'Yandex',
        'google.' => 'Google',
        'bing.com' => 'Bing',
        'duckduckgo.com' => 'DuckDuckGo',
        't.me' => 'Telegram',
        'telegram.' => 'Telegram',
        'vk.com' => 'VK',
        'github.com' => 'GitHub',
        'linkedin.com' => 'LinkedIn',
    ],

    /*
     * User agents of crawlers, link previews, site checkers and scripts. Google's GoogleOther
     * and Google-* agents and Chrome's prefetch proxy do not call themselves bots.
     */
    'bot_pattern' => '/bot|crawl|spider|slurp|preview|googleother|google-|prefetch|checker|fetch|scrap|facebookexternalhit|whatsapp|curl|wget|python|httpclient|http-client|okhttp|axios|headless|lighthouse|monitor|uptime|scan/i',

];
