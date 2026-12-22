<?php

namespace App\Http\Middleware;

use App\Support\Partners;
use Closure;

class PartnerProfitEnabled
{
    public function handle($request, Closure $next)
    {
        abort_unless(Partners::profitSharing(), 404);

        return $next($request);
    }
}
