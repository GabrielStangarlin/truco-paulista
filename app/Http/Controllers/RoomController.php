<?php

namespace App\Http\Controllers;

use App\Truco\BotLevel;
use App\Truco\ChatService;
use App\Truco\RoomService;
use App\Truco\TrucoException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RoomController extends Controller
{
    public function __construct(
        private readonly RoomService $rooms,
        private readonly ChatService $chat,
    ) {}

    public function home(): Response
    {
        return Inertia::render('Home');
    }

    /** Cria uma sala privada e senta quem a criou no lugar 1. O anfitrião escolhe o nível dos bots. */
    public function store(Request $request): RedirectResponse
    {
        $name = $this->rememberName($request);
        $level = $request->validate(['bot_level' => ['nullable', Rule::enum(BotLevel::class)]])['bot_level'] ?? null;
        $room = $this->rooms->create(
            $request->session()->get('player_id'),
            $name,
            $level === null ? BotLevel::Medio : BotLevel::from($level),
        );

        return redirect()->route('rooms.show', $room['code']);
    }

    /** Página da mesa. Quem ainda não está sentado vê o formulário para entrar. */
    public function show(Request $request, string $code): Response|RedirectResponse
    {
        $room = $this->rooms->find($code);
        if ($room === null) {
            return redirect()->route('home')->with('error', 'Sala não encontrada ou expirada.');
        }

        // Abrir o link outra vez é voltar à mesa: o jogador retoma o seu lugar.
        $playerId = $request->session()->get('player_id');
        $this->rooms->touch($room['code'], $playerId);
        $room = $this->rooms->rejoin($room['code'], $playerId);

        return Inertia::render('Room', [
            'initialState' => $this->view($room, $request->session()->get('player_id')),
            'emojis' => ChatService::EMOJIS,
        ]);
    }

    public function join(Request $request, string $code): RedirectResponse
    {
        $name = $this->rememberName($request);
        $seat = $request->integer('seat', -1);

        return $this->attempt(fn () => $this->rooms->join(
            $code, $request->session()->get('player_id'), $name, $seat >= 0 ? $seat : null,
        ), $code);
    }

    public function move(Request $request, string $code): RedirectResponse
    {
        $data = $request->validate(['seat' => ['required', 'integer', 'between:0,3']]);

        return $this->attempt(fn () => $this->rooms->moveSeat($code, $request->session()->get('player_id'), $data['seat']), $code);
    }

    /** Sair da mesa: um bot fica no lugar até o jogador voltar. */
    public function leave(Request $request, string $code): RedirectResponse
    {
        try {
            $room = $this->rooms->leave($code, $request->session()->get('player_id'));
        } catch (TrucoException $e) {
            return redirect()->route('home')->with('error', $e->getMessage());
        }

        $message = $room['game'] === null
            ? 'Saíste da sala.'
            : 'Saíste da mesa. Um bot ficou no teu lugar: abre o link da sala para voltares.';

        return redirect()->route('home')->with('success', $message);
    }

    /** Voltar ao lugar quando um bot estava a jogar por mim. */
    public function rejoin(Request $request, string $code): JsonResponse
    {
        $playerId = $request->session()->get('player_id');

        try {
            $this->rooms->touch($code, $playerId);
            $room = $this->rooms->rejoin($code, $playerId);
        } catch (TrucoException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($this->view($room, $playerId));
    }

    public function start(Request $request, string $code): RedirectResponse
    {
        return $this->attempt(fn () => $this->rooms->start($code, $request->session()->get('player_id')), $code);
    }

    /** Estado da mesa visto por este jogador (pedido pela interface a cada aviso em tempo real). */
    public function state(Request $request, string $code): JsonResponse
    {
        $room = $this->rooms->find($code);
        abort_if($room === null, 404);

        $playerId = $request->session()->get('player_id');
        $this->rooms->touch($room['code'], $playerId);
        $this->rooms->markAbsent($room['code']);

        return response()->json($this->view($this->rooms->findOrFail($code), $playerId));
    }

    public function action(Request $request, string $code): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['play', 'cover', 'truco', 'accept', 'run', 'raise', 'eleven_play', 'eleven_run'])],
            'card' => ['nullable', 'string', 'max:3'],
        ]);

        $playerId = $request->session()->get('player_id');
        $this->rooms->touch($code, $playerId);

        try {
            $room = $this->rooms->act($code, $playerId, $data['action'], $data['card'] ?? null);
        } catch (TrucoException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($this->view($room, $playerId));
    }

    /** Mensagem ou reação na conversa da mesa. */
    public function chat(Request $request, string $code): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['text', 'emoji'])],
            'body' => ['required', 'string', 'max:500'],
        ]);

        try {
            $message = $this->chat->send($code, $request->session()->get('player_id'), $data['kind'], $data['body']);
        } catch (TrucoException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => $message]);
    }

    /** Vista da mesa para este jogador, com as últimas mensagens da conversa. */
    private function view(array $room, ?string $playerId): array
    {
        return [...$this->rooms->view($room, $playerId), 'chat' => $this->chat->messages($room['code'])];
    }

    /** Nome à mesa: o da conta, se houver sessão iniciada; senão o escrito pelo convidado. */
    private function rememberName(Request $request): string
    {
        if ($request->user() !== null) {
            return $request->user()->name;
        }

        $name = trim($request->validate(['name' => ['required', 'string', 'max:20']])['name']);
        $request->session()->put('player_name', $name);

        return $name;
    }

    private function attempt(callable $callback, string $code): RedirectResponse
    {
        try {
            $callback();
        } catch (TrucoException $e) {
            return redirect()->route('rooms.show', $code)->with('error', $e->getMessage());
        }

        return redirect()->route('rooms.show', $code);
    }
}
