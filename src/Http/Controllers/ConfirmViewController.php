<?php

namespace Mu7ic\FilamentVisitStats\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Mu7ic\FilamentVisitStats\VisitTracker;
use Throwable;

/**
 * Receives the confirmation the page's script sends. Always answers 204, so the response tells
 * a caller nothing about whether the view was counted.
 */
class ConfirmViewController
{
    public function __invoke(Request $request, VisitTracker $tracker): Response
    {
        try {
            $tracker->recordConfirmed($request);
        } catch (Throwable $exception) {
            Log::warning('Page view was not recorded.', ['exception' => $exception::class]);
        }

        return new Response('', 204);
    }
}
