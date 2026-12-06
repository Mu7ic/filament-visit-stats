<?php

namespace Mu7ic\FilamentVisitStats\Tests;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Mu7ic\FilamentVisitStats\Http\Middleware\RecordVisit;
use Mu7ic\FilamentVisitStats\VisitTracker;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;

class VisitTrackingTest extends TestCase
{
    private const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

    private const BROWSER_HEADERS = ['User-Agent' => self::BROWSER, 'Accept-Language' => 'ru,en;q=0.9'];

    protected function defineRoutes($router): void
    {
        Route::middleware(RecordVisit::class)->group(function (): void {
            Route::get('/', fn () => response('<p>Home</p>'))->name('home');
            Route::get('/blog/{slug}', fn () => response('<p>Post</p>'))->name('blog.show');
            Route::get('/feed.xml', fn () => response('<rss/>', 200, ['Content-Type' => 'application/rss+xml']))->name('feed');
            Route::get('/preview', fn () => response('<p>Draft</p>'))->name('blog.preview');
            Route::get('/missing', fn () => response('<p>Not found</p>', 404))->name('missing');
            Route::get('/page', fn () => Blade::render('<p>Page</p>@visitStats'))->name('page');
            Route::get('/broken', fn () => Blade::render('<p>Error</p>@visitStats', ['exception' => new RuntimeException]))->name('broken');
        });
    }

    public function test_a_page_view_is_counted_with_its_source_and_an_anonymous_visitor(): void
    {
        $this->get('/blog/hello', [...self::BROWSER_HEADERS, 'Referer' => 'https://yandex.ru/search/?text=laravel'])->assertOk();
        $this->get('/blog/hello', [...self::BROWSER_HEADERS])->assertOk();

        $this->assertEquals(2, DB::table(VisitTracker::table('page_views'))->where('path', '/blog/hello')->value('views'));
        $this->assertSame(['Direct', 'Yandex'], DB::table(VisitTracker::table('sources'))->orderBy('source')->pluck('source')->all());

        $this->assertSame(1, DB::table(VisitTracker::table('visitors'))->count());
        $hash = DB::table(VisitTracker::table('visitors'))->value('visitor_hash');
        $this->assertIsString($hash);
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $hash);
    }

    public function test_links_inside_the_site_are_not_counted_as_a_source(): void
    {
        $this->get('/blog/hello', [...self::BROWSER_HEADERS, 'Referer' => 'http://localhost/'])->assertOk();
        $this->get('/blog/hello', [...self::BROWSER_HEADERS, 'Referer' => 'http://www.localhost/about'])->assertOk();

        $this->assertSame(1, DB::table(VisitTracker::table('page_views'))->count());
        $this->assertSame(0, DB::table(VisitTracker::table('sources'))->count());
    }

    #[TestWith(['Mozilla/5.0 (compatible; YandexBot/3.0; +http://yandex.com/bots)'])]
    #[TestWith(['Mozilla/5.0 (compatible; GoogleOther)'])]
    #[TestWith(['curl/8.4.0'])]
    #[TestWith(['Mozilla/5.0 (Linux; Android 10) Chrome Privacy Preserving Prefetch Proxy'])]
    public function test_bots_and_scripts_are_not_counted(string $userAgent): void
    {
        $this->get('/', ['User-Agent' => $userAgent])->assertOk();

        $this->assertSame(0, DB::table(VisitTracker::table('page_views'))->count());
    }

    public function test_prefetch_errors_non_html_and_ignored_routes_are_not_counted(): void
    {
        config(['visit-stats.ignored_routes' => ['blog.preview']]);

        $this->get('/', [...self::BROWSER_HEADERS, 'Sec-Purpose' => 'prefetch'])->assertOk();
        $this->get('/missing', [...self::BROWSER_HEADERS])->assertNotFound();
        $this->get('/feed.xml', [...self::BROWSER_HEADERS])->assertOk();
        $this->get('/preview', [...self::BROWSER_HEADERS])->assertOk();

        $this->assertSame(0, DB::table(VisitTracker::table('page_views'))->count());
    }

    public function test_the_application_can_skip_its_own_visits(): void
    {
        VisitTracker::ignoreRequestsUsing(fn (Request $request): bool => $request->header('X-Owner') === 'yes');

        $this->get('/', [...self::BROWSER_HEADERS, 'X-Owner' => 'yes'])->assertOk();
        $this->get('/', [...self::BROWSER_HEADERS])->assertOk();

        $this->assertEquals(1, DB::table(VisitTracker::table('page_views'))->sum('views'));
    }

    public function test_a_counter_failure_does_not_break_the_page(): void
    {
        config(['visit-stats.tables.page_views' => 'missing_table']);

        $this->get('/', [...self::BROWSER_HEADERS])->assertOk()->assertSee('Home');
    }

    public function test_old_visitor_hashes_are_pruned_and_totals_are_kept(): void
    {
        $today = VisitTracker::today();
        DB::table(VisitTracker::table('visitors'))->insert([
            ['date' => $today->subDays(91)->toDateString(), 'visitor_hash' => str_repeat('a', 64)],
            ['date' => $today->subDays(5)->toDateString(), 'visitor_hash' => str_repeat('b', 64)],
        ]);
        DB::table(VisitTracker::table('page_views'))->insert(['date' => $today->subDays(91)->toDateString(), 'path' => '/', 'views' => 3]);

        $this->assertSame(0, Artisan::call('visit-stats:prune'));

        $this->assertSame([str_repeat('b', 64)], DB::table(VisitTracker::table('visitors'))->pluck('visitor_hash')->all());
        $this->assertSame(1, DB::table(VisitTracker::table('page_views'))->count());
    }

    public function test_a_script_that_only_borrows_a_browser_name_is_not_counted(): void
    {
        $this->get('/', ['User-Agent' => self::BROWSER, 'Accept-Language' => ''])->assertOk();
        $this->get('https://localhost/', self::BROWSER_HEADERS)->assertOk();
        $this->assertSame(0, DB::table(VisitTracker::table('page_views'))->count());

        $this->get('https://localhost/', [...self::BROWSER_HEADERS, 'Sec-Fetch-Mode' => 'navigate', 'Sec-Fetch-Dest' => 'document'])->assertOk();
        $this->assertEquals(1, DB::table(VisitTracker::table('page_views'))->sum('views'));

        config(['visit-stats.require_browser_headers' => false]);
        $this->get('/', ['User-Agent' => self::BROWSER, 'Accept-Language' => ''])->assertOk();
        $this->assertEquals(2, DB::table(VisitTracker::table('page_views'))->sum('views'));
    }

    public function test_in_script_mode_a_view_is_counted_only_when_the_page_script_confirms_it(): void
    {
        config(['visit-stats.confirm' => 'script']);

        $html = $this->get('/page', [...self::BROWSER_HEADERS, 'Referer' => 'https://yandex.ru/'])->assertOk()->getContent();
        $this->assertSame(0, DB::table(VisitTracker::table('page_views'))->count());

        $this->assertIsString($html);
        $this->assertSame(1, preg_match('/<script defer src="\/visit-stats\/script\.js\?v=[0-9a-f]{8}" data-url="\/visit-stats\/view" data-path="\/page" data-token="([0-9a-f]{40})"><\/script>/', $html, $match));
        $this->get('/visit-stats/script.js')->assertOk()->assertHeader('Content-Type', 'text/javascript; charset=utf-8');

        $confirmation = ['path' => '/page', 'token' => $match[1] ?? '', 'referrer' => 'https://yandex.ru/search/'];
        $this->post('/visit-stats/view', $confirmation, self::BROWSER_HEADERS)->assertNoContent();

        $this->assertEquals(1, DB::table(VisitTracker::table('page_views'))->where('path', '/page')->value('views'));
        $this->assertSame(['Yandex'], DB::table(VisitTracker::table('sources'))->pluck('source')->all());
        $this->assertSame(1, DB::table(VisitTracker::table('visitors'))->count());
    }

    public function test_a_confirmation_is_rejected_without_a_valid_token_or_from_another_site(): void
    {
        config(['visit-stats.confirm' => 'script']);

        $html = (string) $this->get('/page', self::BROWSER_HEADERS)->getContent();
        preg_match('/data-token="([0-9a-f]{40})"/', $html, $match);
        $token = $match[1] ?? '';

        $this->post('/visit-stats/view', ['path' => '/page', 'token' => str_repeat('0', 40)], self::BROWSER_HEADERS)->assertNoContent();
        $this->post('/visit-stats/view', ['path' => '/admin', 'token' => $token], self::BROWSER_HEADERS)->assertNoContent();
        $this->post('/visit-stats/view', ['path' => '/page', 'token' => $token], ['User-Agent' => self::BROWSER, 'Accept-Language' => ''])->assertNoContent();
        $this->post('/visit-stats/view', ['path' => '/page', 'token' => $token], [...self::BROWSER_HEADERS, 'Sec-Fetch-Site' => 'cross-site'])->assertNoContent();
        $this->post('/visit-stats/view', ['path' => '/page', 'token' => $token], ['User-Agent' => 'python-requests/2.32', 'Accept-Language' => 'en'])->assertNoContent();

        $this->assertSame(0, DB::table(VisitTracker::table('page_views'))->count());

        config(['visit-stats.confirm' => 'server']);
        $this->post('/visit-stats/view', ['path' => '/page', 'token' => $token], self::BROWSER_HEADERS)->assertNoContent();
        $this->assertSame(0, DB::table(VisitTracker::table('page_views'))->count());
    }

    public function test_the_script_is_left_out_of_pages_that_are_not_counted(): void
    {
        $this->get('/page', self::BROWSER_HEADERS)->assertOk()->assertDontSee('<script', false);

        config(['visit-stats.confirm' => 'script', 'visit-stats.ignored_routes' => ['blog.*']]);
        VisitTracker::ignoreRequestsUsing(fn (Request $request): bool => $request->header('X-Owner') === 'yes');

        $this->get('/page', self::BROWSER_HEADERS)->assertOk()->assertSee('<script', false);
        $this->get('/page', ['User-Agent' => 'Mozilla/5.0 (compatible; YandexBot/3.0)'])->assertOk()->assertDontSee('<script', false);
        $this->get('/page', [...self::BROWSER_HEADERS, 'X-Owner' => 'yes'])->assertOk()->assertDontSee('<script', false);
        $this->get('/broken', self::BROWSER_HEADERS)->assertOk()->assertDontSee('<script', false);
    }
}
