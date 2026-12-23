<?php

namespace App\Http\Middleware;

use App\Support\Agents;
use Closure;
use Illuminate\Http\Request;

class AgentsEnabled
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(Agents::enabled(), 404);

        return $next($request);
    }
}
