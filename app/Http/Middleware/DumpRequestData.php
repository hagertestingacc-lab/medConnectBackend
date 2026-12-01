<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DumpRequestData
{
    public function handle(Request $request, Closure $next): Response
    {
        dd([
            'body' => $request->all(),
            'token' => $request->bearerToken(),
        ]);
    }
}
