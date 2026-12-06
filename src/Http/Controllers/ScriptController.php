<?php

namespace Mu7ic\FilamentVisitStats\Http\Controllers;

use Illuminate\Http\Response;
use Mu7ic\FilamentVisitStats\VisitTracker;

/**
 * Serves the confirmation script from the package, so nothing has to be published or built.
 */
class ScriptController
{
    public function __invoke(): Response
    {
        return new Response((string) file_get_contents(VisitTracker::scriptPath()), 200, [
            'Content-Type' => 'text/javascript; charset=utf-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
