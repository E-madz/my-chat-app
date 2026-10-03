<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TouchVisitor
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->user('widget')?->touchLastSeen();

        return $next($request);
    }
}
