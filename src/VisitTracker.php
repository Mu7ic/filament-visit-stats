<?php

namespace Mu7ic\FilamentVisitStats;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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

    public function shouldRecord(Request $request, Response $response): bool
    {
        $routeName = $request->route()?->getName();

        if (! $request->isMethod('GET')
            || $response->getStatusCode() !== 200
            || ! str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')
            || $request->headers->has('X-Livewire')
            || $this->isPrefetch($request)
            || preg_match($this->string('visit-stats.bot_pattern'), (string) $request->userAgent()) !== 0) {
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
        $today = self::today()->toDateString();
        $path = Str::limit('/'.ltrim($request->path(), '/'), 250, '');

        DB::table(self::table('page_views'))->upsert(
            [['date' => $today, 'path' => $path, 'views' => 1]],
            ['date', 'path'],
            ['views' => DB::raw('views + 1')],
        );

        $source = $this->source($request);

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
        $host = strtolower((string) parse_url((string) $request->headers->get('referer'), PHP_URL_HOST));

        if ($host === '') {
            $label = __('visit-stats::visit-stats.direct');

            return is_string($label) ? $label : 'Direct';
        }

        if ($host === strtolower($request->getHost())) {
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
