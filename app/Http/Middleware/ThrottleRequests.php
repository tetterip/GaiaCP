<?php

namespace App\Http\Middleware;

use App\Support\IpNetwork;
use Illuminate\Routing\Middleware\ThrottleRequests as LaravelThrottleRequests;

/** Laravel's `throttle:` middleware, with visitors counted by network, so a new IPv6 address is not a new count (IpNetwork). */
class ThrottleRequests extends LaravelThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        return $request->user() === null && $request->route() !== null
            ? sha1($request->route()->getDomain().'|'.IpNetwork::of($request->ip()))
            : parent::resolveRequestSignature($request);
    }
}
