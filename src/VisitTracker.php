<?php

namespace Mu7ic\FilamentVisitStats;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Counts views of public pages without cookies or stored IP addresses.
 *
 * A unique visitor is a keyed hash of the IP address and browser. The key is random, lives in the
 * cache for one day and is then discarded, so a stored hash cannot be linked to a person or to the
 * same visitor on another day.
 */
class VisitTracker
{
    /** @var list<Closure(Request): bool> */
    private static array $ignoreCallbacks = [];

    public function __construct(private Repository $config) {}

    /**
     * Skip requests the callback returns true for, for example the site owner's own visits.
     *
     * @param  Closure(Request): bool  $callback
     */
    public static function ignoreRequestsUsing(Closure $callback): void
    {
        self::$ignoreCallbacks[] = $callback;
    }

    public static function flushIgnoreCallbacks(): void
    {
        self::$ignoreCallbacks = [];
    }

    /**
     * Whether the middleware should count this response. In script mode the page's script
     * confirms the view instead, so the middleware counts nothing.
     */
    public function shouldRecord(Request $request, Response $response): bool
    {
        return ! $this->confirmsWithScript()
            && $response->getStatusCode() === 200
            && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')
            && $this->tracks($request)
            && $this->sentByBrowser($request, 'navigation');
    }

    public function confirmsWithScript(): bool
    {
        return $this->string('visit-stats.confirm') === 'script';
    }

    /**
     * Whether views of the requested page are counted at all: a public page opened by something
     * that does not call itself a bot and that the application did not ask to skip.
     */
    public function tracks(Request $request): bool
    {
        $routeName = $request->route()?->getName();

        if (! $request->isMethod('GET')
            || $request->headers->has('X-Livewire')
            || $this->isPrefetch($request)
            || $this->isDeclaredBot($request)) {
            return false;
        }

        if (is_string($routeName) && (str_starts_with($routeName, 'filament.')
            || str_starts_with($routeName, 'livewire.')
            || Str::is($this->list('visit-stats.ignored_routes'), $routeName))) {
            return false;
        }

        if (Str::is($this->list('visit-stats.ignored_paths'), $request->path())) {
            return false;
        }

        foreach (self::$ignoreCallbacks as $callback) {
            if ($callback($request) === true) {
                return false;
            }
        }

        return true;
    }

    public function record(Request $request): void
    {
        $this->store($request, self::pathOf($request), (string) $request->headers->get('referer'));
    }

    /**
     * The script tag that confirms the view from the browser, or an empty string when the page
     * is not counted. Rendered by the @visitStats Blade directive.
     */
    public function scriptTag(Request $request, bool $isErrorPage = false): HtmlString
    {
        if ($isErrorPage || ! $this->confirmsWithScript() || ! $this->tracks($request)) {
            return new HtmlString('');
        }

        $path = self::pathOf($request);
        $seconds = $this->config->get('visit-stats.script.count_after_seconds');
        $nonce = Vite::cspNonce();

        $attributes = [
            'src' => route('visit-stats.script', ['v' => substr(md5_file(self::scriptPath()) ?: '', 0, 8)], false),
            'data-url' => route('visit-stats.view', [], false),
            'data-path' => $path,
            'data-token' => $this->token($path, self::today()->toDateString()),
            'data-wait' => is_numeric($seconds) ? (string) max(0, (int) $seconds) : '',
            'nonce' => is_string($nonce) ? $nonce : '',
        ];

        $html = '';

        foreach (array_filter($attributes, fn (string $value): bool => $value !== '') as $name => $value) {
            $html .= ' '.$name.'="'.e($value).'"';
        }

        return new HtmlString('<script defer'.$html.'></script>');
    }

    /**
     * Counts a view the page's script has confirmed. The token proves the page was served by
     * this application today or yesterday, so the endpoint cannot be fed arbitrary paths.
     */
    public function recordConfirmed(Request $request): bool
    {
        $path = $request->input('path');
        $token = $request->input('token');
        $referrer = $request->input('referrer');

        if (! $this->confirmsWithScript()
            || ! is_string($path) || ! is_string($token) || strlen($path) > 255
            || $this->isDeclaredBot($request)
            || ! $this->sentByBrowser($request, 'script')) {
            return false;
        }

        $today = self::today();

        if (! hash_equals($this->token($path, $today->toDateString()), $token)
            && ! hash_equals($this->token($path, $today->subDay()->toDateString()), $token)) {
            return false;
        }

        $this->store($request, $path, is_string($referrer) ? $referrer : '');

        return true;
    }

    public static function scriptPath(): string
    {
        return __DIR__.'/../resources/js/visit-stats.js';
    }

    private function store(Request $request, string $path, string $referrer): void
    {
        $today = self::today()->toDateString();

        DB::table(self::table('page_views'))->upsert(
            [['date' => $today, 'path' => $path, 'views' => 1]],
            ['date', 'path'],
            ['views' => DB::raw('views + 1')],
        );

        $source = $this->sourceOf($referrer, $request->getHost());

        if ($source !== null) {
            DB::table(self::table('sources'))->upsert(
                [['date' => $today, 'source' => $source, 'views' => 1]],
                ['date', 'source'],
                ['views' => DB::raw('views + 1')],
            );
        }

        DB::table(self::table('visitors'))->insertOrIgnore([
            'date' => $today,
            'visitor_hash' => hash_hmac('sha256', $request->ip().'|'.$request->userAgent(), $this->dailyKey($today)),
        ]);
    }

    /**
     * Where the view came from; null for a link inside the site, which is not a new arrival.
     */
    public function source(Request $request): ?string
    {
        return $this->sourceOf((string) $request->headers->get('referer'), $request->getHost());
    }

    private function sourceOf(string $referrer, string $siteHost): ?string
    {
        $host = strtolower((string) parse_url($referrer, PHP_URL_HOST));

        if ($host === '') {
            $label = __('visit-stats::visit-stats.direct');

            return is_string($label) ? $label : 'Direct';
        }

        if (Str::after($host, 'www.') === Str::after(strtolower($siteHost), 'www.')) {
            return null;
        }

        /** @var array<string, string> $knownSources */
        $knownSources = $this->config->get('visit-stats.known_sources', []);

        foreach ($knownSources as $needle => $name) {
            if (str_contains($host, $needle)) {
                return $name;
            }
        }

        return Str::limit(Str::after($host, 'www.'), 100, '');
    }

    /**
     * The start of the current day in the statistics time zone.
     */
    public static function today(): CarbonImmutable
    {
        $timezone = config('visit-stats.timezone');

        return CarbonImmutable::now(is_string($timezone) && $timezone !== '' ? $timezone : config()->string('app.timezone'))->startOfDay();
    }

    /**
     * @param  'page_views'|'sources'|'visitors'  $name
     */
    public static function table(string $name): string
    {
        return config()->string('visit-stats.tables.'.$name);
    }

    private static function pathOf(Request $request): string
    {
        return Str::limit('/'.ltrim($request->path(), '/'), 250, '');
    }

    private function token(string $path, string $date): string
    {
        return substr(hash_hmac('sha256', 'view|'.$path, $this->dailyKey($date)), 0, 40);
    }

    private function isDeclaredBot(Request $request): bool
    {
        return preg_match($this->string('visit-stats.bot_pattern'), (string) $request->userAgent()) !== 0;
    }

    /**
     * Scripts that borrow a browser's name rarely send the headers a browser adds on its own.
     * Every browser sends Accept-Language; current ones also describe each request with
     * Sec-Fetch-* headers, but only to HTTPS sites, so those are checked on secure requests.
     *
     * @param  'navigation'|'script'  $kind
     */
    private function sentByBrowser(Request $request, string $kind): bool
    {
        if ($this->config->get('visit-stats.require_browser_headers') === false) {
            return true;
        }

        if (trim((string) $request->headers->get('Accept-Language')) === '') {
            return false;
        }

        if ($kind === 'script') {
            return in_array($request->headers->get('Sec-Fetch-Site'), [null, 'same-origin'], true);
        }

        return ! $request->isSecure()
            || ($request->headers->get('Sec-Fetch-Mode') === 'navigate' && $request->headers->get('Sec-Fetch-Dest') === 'document');
    }

    private function isPrefetch(Request $request): bool
    {
        $purpose = strtolower((string) $request->headers->get('Sec-Purpose', $request->headers->get('Purpose', '')));

        return str_contains($purpose, 'prefetch') || str_contains($purpose, 'prerender');
    }

    private function dailyKey(string $date): string
    {
        return Cache::remember('visit-stats:key:'.$date, now()->addDays(2), fn (): string => bin2hex(random_bytes(32)));
    }

    private function string(string $key): string
    {
        $value = $this->config->get($key);

        return is_string($value) ? $value : '';
    }

    /**
     * @return list<string>
     */
    private function list(string $key): array
    {
        $value = $this->config->get($key, []);

        return is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
    }
}
