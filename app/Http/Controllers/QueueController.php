<?php

namespace App\Http\Controllers;

use App\Matchmaking\MatchmakingService;
use App\Truco\TrucoException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Fila automática: "Jogar agora", ecrã de procura e cancelar. */
class QueueController extends Controller
{
    public function __construct(private readonly MatchmakingService $queue) {}

    /** Ecrã "À procura de partida". Sem procura ativa, volta à página inicial. */
    public function show(Request $request): Response|RedirectResponse
    {
        $status = $this->queue->status($request->session()->get('player_id'));

        return match ($status['status']) {
            'none' => redirect()->route('home'),
            'found' => redirect()->route('rooms.show', $status['room']),
            default => Inertia::render('Queue', ['initialStatus' => $status]),
        };
    }

    /** Entrar na fila. Contas entram com os seus pontos; convidados com 1000. */
    public function join(Request $request): RedirectResponse
    {
        // "Procurar nova partida" no fim de uma mesa: o convidado mantém o nome que já usou.
        if (! $request->filled('name') && $request->session()->has('player_name')) {
            $request->merge(['name' => $request->session()->get('player_name')]);
        }
        $name = $this->rememberName($request);

        try {
            $this->queue->join($request->session()->get('player_id'), $name, $request->user()?->rating);
        } catch (TrucoException $e) {
            return redirect()->route('home')->with('error', $e->getMessage());
        }

        return redirect()->route('queue.show');
    }

    /**
     * Estado da procura (a página pergunta a cada 3 s). Também dá uma volta
     * ao emparelhamento, para a fila andar mesmo sem a tarefa agendada.
     */
    public function state(Request $request): JsonResponse
    {
        $playerId = $request->session()->get('player_id');
        // ?oculto=1: o ecrã da fila está escondido (outra app); conta como presente,
        // mas quando houver mesa recebe a notificação push.
        $visible = ! $request->boolean('oculto');
        $status = $this->queue->status($playerId, $visible);
        if ($status['status'] === 'waiting') {
            $this->queue->tick();
            $status = $this->queue->status($playerId, $visible);
        }

        return response()->json($status);
    }

    public function leave(Request $request): RedirectResponse
    {
        $this->queue->leave($request->session()->get('player_id'));

        return redirect()->route('home')->with('success', 'Saíste da fila.');
    }
}
