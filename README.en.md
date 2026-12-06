# Cookieless visit statistics for Filament

[![Tests](https://github.com/Mu7ic/filament-visit-stats/actions/workflows/tests.yml/badge.svg)](https://github.com/Mu7ic/filament-visit-stats/actions/workflows/tests.yml)
[![Latest version](https://img.shields.io/packagist/v/mu7ic/filament-visit-stats.svg)](https://packagist.org/packages/mu7ic/filament-visit-stats)
[![License](https://img.shields.io/github/license/Mu7ic/filament-visit-stats)](LICENSE)

[Русская версия](README.md)

<p class="filament-hidden"><img src="https://raw.githubusercontent.com/Mu7ic/filament-visit-stats/main/art/cover.jpg" alt="Visit statistics widgets on a Filament dashboard"></p>

A Filament 5 plugin that counts your site's traffic itself and shows it on the panel dashboard:
visitors and page views for today, 7 and 30 days, a daily chart, top pages and traffic sources.

It sets no cookies, stores no IP addresses and sends nothing to third parties, so it needs no
consent banner and the data stays in your database.

Supports Filament 5, Laravel 12 and 13 on PHP 8.2 or newer.

## How it differs from other packages

- **No personal data.** Only daily totals are stored: views per page, visits per source and an
  anonymous visitor hash. The hash key is random and lives for one day, so a hash cannot be linked
  to a person or to the same visitor on another day.
- **Bots are left out.** Crawlers, link previews, uptime monitors and scripts are filtered out,
  including GoogleOther and browser prefetch requests that do not call themselves bots.
- **No slowdown.** The view is recorded after the response is sent, and a counter error never
  breaks a page.
- **Ready-made widgets.** One `->plugin()` call adds four widgets to the panel dashboard.

## Installation

```bash
composer require mu7ic/filament-visit-stats
php artisan vendor:publish --tag=visit-stats-migrations
php artisan migrate
```

Register the plugin:

```php
use Mu7ic\FilamentVisitStats\VisitStatsPlugin;

$panel->plugin(VisitStatsPlugin::make());
```

Add the middleware to your public pages, for example in `bootstrap/app.php`:

```php
use Mu7ic\FilamentVisitStats\Http\Middleware\RecordVisit;

$middleware->web(append: [RecordVisit::class]);
```

Prune old visitor hashes on a schedule in `routes/console.php`:

```php
Schedule::command('visit-stats:prune')->daily();
```

## What is counted

GET requests that return an HTML page with status 200. Filament panels, Livewire requests, bots,
scripts, prefetch requests, errors, non-HTML responses and the `ignored_routes` and
`ignored_paths` patterns are skipped. To skip your own visits:

```php
VisitTracker::ignoreRequestsUsing(fn (Request $request): bool => $request->user()?->is_admin === true);
```

## Configuration

Publish with `php artisan vendor:publish --tag=visit-stats-config`.

| Key | Default | Purpose |
| --- | --- | --- |
| `timezone` | app time zone | time zone for days, or `VISIT_STATS_TIMEZONE` |
| `keep_visitor_days` | `90` | days to keep anonymous visitor hashes |
| `tables` | `visit_stats_*` | table names |
| `ignored_routes`, `ignored_paths` | `[]` | `Str::is()` patterns that are not counted |
| `known_sources` | Yandex, Google, Telegram and more | readable names for known referrers |
| `bot_pattern` | crawler list | user agent regular expression |

Widget labels come in English and Russian; publish them with the `visit-stats-translations` tag.

Behind nginx, a load balancer or Cloudflare, configure trusted proxies: unique visitors are
counted by IP address and browser.

## Author

Built and maintained by [Mu7ic](https://devfolio.su), a Laravel developer for web applications,
admin panels and integrations. Need help with a project? Get in touch at
[devfolio.su](https://devfolio.su/contact).

## License

MIT, see [LICENSE](LICENSE).
