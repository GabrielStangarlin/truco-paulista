<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cada visitante recebe um id de jogador guardado na sessão. Convidados
 * jogam sem conta; quem tem sessão iniciada usa sempre o id da conta, para
 * reencontrar o lugar em qualquer browser e somar pontos no ranking.
 */
class EnsurePlayerIdentity
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null) {
            $request->session()->put('player_id', $user->playerId());
            $request->session()->put('player_name', $user->name);
        } elseif (! $request->session()->has('player_id') || str_starts_with($request->session()->get('player_id'), 'u:')) {
            $request->session()->put('player_id', (string) Str::uuid());
        }

        return $next($request);
    }
}
