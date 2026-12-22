<?php

namespace App\Http\Middleware;

use App\Support\Partners;
use Closure;

class PartnersEnabled
{
    public function handle($request, Closure $next)
    {
        abort_unless(Partners::enabled(), 404);

        return $next($request);
    }
}
