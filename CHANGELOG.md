# Changelog

## 1.1.0 - 2026-12-06

- Script confirmation mode (`VISIT_STATS_CONFIRM=script` and the `@visitStats` directive): a view
  is counted only after the visitor interacts with the page, which leaves out bots that copy a
  browser's headers.
- Requests without `Accept-Language` or, over HTTPS, without `Sec-Fetch-*` navigation headers are
  no longer counted. Set `require_browser_headers` to `false` to keep the old behaviour.
- Fixed the site's own `www.` address showing up as a traffic source.

## 1.0.0 - 2026-12-05

- Cookieless visit counting middleware: daily page views, traffic sources and anonymous visitors.
- Bot, prefetch and Filament request filtering, configurable ignored routes and paths.
- Filament plugin with four dashboard widgets: overview, daily chart, top pages and sources.
- `visit-stats:prune` command for old visitor hashes.
- Labels in English and Russian.
