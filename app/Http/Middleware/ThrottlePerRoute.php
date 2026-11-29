<?php

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * Laravel's plain `throttle:10,1` keeps one counter per user/IP for every route that uses it, so a
 * page polling one route (auction state, event views) used up the sign-in form's 10 a minute and it
 * answered 429. Here each route counts on its own. Named limiters (the API's) are not affected.
 */
class ThrottlePerRoute extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $route = $request->route();

        return sha1(parent::resolveRequestSignature($request).'|'.$request->method().'|'.($route?->uri() ?? ''));
    }
}
