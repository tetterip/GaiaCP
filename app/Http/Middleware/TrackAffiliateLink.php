<?php

namespace App\Http\Middleware;

use App\Affiliates\Affiliates;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Client area and public pages: a page opened with ?ref=code keeps that affiliate's code (Affiliates::track()). */
class TrackAffiliateLink
{
    public function __construct(private Affiliates $affiliates) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && $request->query->has(Affiliates::PARAMETER)) {
            $this->affiliates->track($request);
        }

        return $next($request);
    }
}
