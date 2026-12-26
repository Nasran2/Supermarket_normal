<?php

namespace App\Http\Middleware;

use App\Support\Scale;
use Closure;

class ScaleEnabled
{
    public function handle($request, Closure $next)
    {
        abort_unless(Scale::enabled(), 404);

        return $next($request);
    }
}
