<?php

namespace Mu7ic\FilamentVisitStats\Tests;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Mu7ic\FilamentVisitStats\Http\Middleware\RecordVisit;
use Mu7ic\FilamentVisitStats\VisitTracker;
use PHPUnit\Framework\Attributes\TestWith;

class VisitTrackingTest extends TestCase
{
    private const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

    protected function defineRoutes($router): void
    {
        Route::middleware(RecordVisit::class)->group(function (): void {
            Route::get('/', fn () => response('<p>Home</p>'))->name('home');
            Route::get('/blog/{slug}', fn () => response('<p>Post</p>'))->name('blog.show');
            Route::get('/feed.xml', fn () => response('<rss/>', 200, ['Content-Type' => 'application/rss+xml']))->name('feed');
            Route::get('/preview', fn () => response('<p>Draft</p>'))->name('blog.preview');
            Route::get('/missing', fn () => response('<p>Not found</p>', 404))->name('missing');
        });
    }

    public function test_a_page_view_is_counted_with_its_source_and_an_anonymous_visitor(): void
    {
        $this->get('/blog/hello', ['User-Agent' => self::BROWSER, 'Referer' => 'https://yandex.ru/search/?text=laravel'])->assertOk();
        $this->get('/blog/hello', ['User-Agent' => self::BROWSER])->assertOk();

        $this->assertEquals(2, DB::table(VisitTracker::table('page_views'))->where('path', '/blog/hello')->value('views'));
        $this->assertSame(['Direct', 'Yandex'], DB::table(VisitTracker::table('sources'))->orderBy('source')->pluck('source')->all());

        $this->assertSame(1, DB::table(VisitTracker::table('visitors'))->count());
        $hash = DB::table(VisitTracker::table('visitors'))->value('visitor_hash');
        $this->assertIsString($hash);
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $hash);
    }

    public function test_links_inside_the_site_are_not_counted_as_a_source(): void
    {
        $this->get('/blog/hello', ['User-Agent' => self::BROWSER, 'Referer' => 'http://localhost/'])->assertOk();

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

        $this->get('/', ['User-Agent' => self::BROWSER, 'Sec-Purpose' => 'prefetch'])->assertOk();
        $this->get('/missing', ['User-Agent' => self::BROWSER])->assertNotFound();
        $this->get('/feed.xml', ['User-Agent' => self::BROWSER])->assertOk();
        $this->get('/preview', ['User-Agent' => self::BROWSER])->assertOk();

        $this->assertSame(0, DB::table(VisitTracker::table('page_views'))->count());
    }

    public function test_the_application_can_skip_its_own_visits(): void
    {
        VisitTracker::ignoreRequestsUsing(fn (Request $request): bool => $request->header('X-Owner') === 'yes');

        $this->get('/', ['User-Agent' => self::BROWSER, 'X-Owner' => 'yes'])->assertOk();
        $this->get('/', ['User-Agent' => self::BROWSER])->assertOk();

        $this->assertEquals(1, DB::table(VisitTracker::table('page_views'))->sum('views'));
    }

    public function test_a_counter_failure_does_not_break_the_page(): void
    {
        config(['visit-stats.tables.page_views' => 'missing_table']);

        $this->get('/', ['User-Agent' => self::BROWSER])->assertOk()->assertSee('Home');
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
}
