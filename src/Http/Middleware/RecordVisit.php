<?php

namespace Mu7ic\FilamentVisitStats\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Mu7ic\FilamentVisitStats\VisitTracker;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Counts the view after the response has been sent, so visitors never wait for the counter
 * and a counter failure never breaks a page.
 */
class RecordVisit
{
    public function __construct(private VisitTracker $tracker) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! $this->tracker->shouldRecord($request, $response)) {
            return;
        }

        try {
            $this->tracker->record($request);
        } catch (Throwable $exception) {
            Log::warning('Page view was not recorded.', ['exception' => $exception::class]);
        }
    }
}
