<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Cada visitante recebe um id de jogador guardado na sessão (sem precisar de conta). */
class EnsurePlayerIdentity
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->session()->has('player_id')) {
            $request->session()->put('player_id', (string) Str::uuid());
        }

        return $next($request);
    }
}
