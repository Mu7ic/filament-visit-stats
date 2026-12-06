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
  including GoogleOther and browser prefetch requests that do not call themselves bots. Bots that
  pretend to be a browser are stopped by [script confirmation](#bots-that-pretend-to-be-a-browser).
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

## Bots that pretend to be a browser

Some bots call themselves a regular Chrome or Safari, so the user agent does not give them away.
The package stops them in two steps.

**Browser headers.** A request is counted only if it carries the headers a browser adds on its
own: `Accept-Language` and, over HTTPS, `Sec-Fetch-Mode: navigate` with `Sec-Fetch-Dest: document`.
Scripts that only borrow a browser's name rarely send them. The check is on by default; turn it off
with `require_browser_headers`.

**Script confirmation.** A bot can copy the headers too. For that, switch to `script` mode: a view
is counted only once the visitor scrolls, moves the pointer, touches the screen or presses a key.

```dotenv
VISIT_STATS_CONFIRM=script
```

Add the directive to your layout before `</body>`:

```blade
@visitStats
```

It prints one `<script defer>` tag of about a kilobyte. The script sets no cookies and stores
nothing in the browser. Pages that are not counted (errors, admin visits, ignored routes) get no
tag. The `RecordVisit` middleware records nothing in this mode and can stay in place.

Things to know:

- a visitor who opens a page and leaves without touching it is not counted. To also count people
  who only read the first screen, set `script.count_after_seconds`, for example to `15`;
- visitors with JavaScript turned off are not counted;
- with a Content Security Policy the tag gets the nonce from `Vite::useCspNonce()`. The script
  reports to `/visit-stats/view` on the same domain, so `connect-src 'self'` is enough;
- search engines see the site as before: the mode only changes what is counted.

## Configuration

Publish with `php artisan vendor:publish --tag=visit-stats-config`.

| Key | Default | Purpose |
| --- | --- | --- |
| `timezone` | app time zone | time zone for days, or `VISIT_STATS_TIMEZONE` |
| `confirm` | `server` | `server` counts a view when the page is served, `script` waits for the page script; or `VISIT_STATS_CONFIRM` |
| `require_browser_headers` | `true` | count only requests that carry browser headers |
| `script.prefix` | `visit-stats` | URL prefix of the script and its reporting address |
| `script.count_after_seconds` | `null` | seconds after which an idle visitor is counted |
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
