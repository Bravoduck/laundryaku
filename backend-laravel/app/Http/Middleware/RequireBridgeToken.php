<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireBridgeToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) config('laundryaku.bridge_token');
        if ($token === '') {
            return response()->json(['message' => 'Bridge token belum dikonfigurasi.'], 503);
        }
        if (! hash_equals($token, (string) $request->bearerToken())) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }
        return $next($request);
    }
}
