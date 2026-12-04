<?php

namespace App\Http\Controllers;

use App\Progression\ProgressionService;
use App\Truco\BotLevel;
use App\Truco\ChatService;
use App\Truco\RoomService;
use App\Truco\TrucoException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RoomController extends Controller
{
    public function __construct(
        private readonly RoomService $rooms,
        private readonly ChatService $chat,
    ) {}

    public function home(Request $request, ProgressionService $progression): Response
    {
        $user = $request->user();

        return Inertia::render('Home', [
            'publicRooms' => $this->rooms->publicRooms(),
            // Missões do dia (criadas na primeira visita do dia). Convidados não têm.
            'missions' => $user === null ? null : $progression->missionsView($user),
        ]);
    }

    /**
     * Cria uma sala e senta quem a criou no lugar 1. O anfitrião escolhe o
     * nível dos bots, se os bots falam e se a sala é privada.
     */
    public function store(Request $request): RedirectResponse
    {
        $name = $this->rememberName($request);
        $data = $request->validate([
            'bot_level' => ['nullable', Rule::enum(BotLevel::class)],
            'bot_talk' => ['nullable', 'boolean'],
            'private' => ['nullable', 'boolean'],
        ]);

        $room = $this->rooms->create(
            $request->session()->get('player_id'),
            $name,
            BotLevel::tryFrom($data['bot_level'] ?? '') ?? BotLevel::Medio,
            (bool) ($data['bot_talk'] ?? true),
            (bool) ($data['private'] ?? true),
        );

        return redirect()->route('rooms.show', $room['code']);
    }

    /** O anfitrião muda as opções da sala (nível dos bots, falas, sala privada). */
    public function options(Request $request, string $code): JsonResponse
    {
        $data = $request->validate([
            'bot_level' => ['nullable', Rule::enum(BotLevel::class)],
            'bot_talk' => ['nullable', 'boolean'],
            'private' => ['nullable', 'boolean'],
        ]);
        $playerId = $request->session()->get('player_id');

        try {
            $room = $this->rooms->updateOptions(
                $code,
                $playerId,
                isset($data['bot_level']) ? BotLevel::from($data['bot_level']) : null,
                isset($data['bot_talk']) ? (bool) $data['bot_talk'] : null,
                isset($data['private']) ? (bool) $data['private'] : null,
            );
        } catch (TrucoException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($this->view($room, $playerId));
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
        // Quem perdeu a ligação e voltou retoma o lugar; quem não responde há muito fica ausente.
        $this->rooms->returnIfDisconnected($room['code'], $playerId);
        $this->rooms->markAbsent($room['code']);

        return response()->json($this->view($this->rooms->findOrFail($code), $playerId));
    }

    public function action(Request $request, string $code): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['play', 'cover', 'truco', 'accept', 'run', 'raise', 'eleven_play', 'eleven_run'])],
            // Só códigos de carta do baralho (ex.: "Ae", "4p"); se a carta é mesmo
            // do jogador e se é a vez dele, quem decide é o motor do jogo.
            'card' => ['nullable', 'required_if:action,play,cover', 'string', 'regex:/^[4567QJKA23][oecp]$/'],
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

        $name = $request->validate(['name' => ['required', 'string', 'max:20']])['name'];
        // Sem caracteres invisíveis nem espaços a mais, para ninguém se fazer passar por outro.
        $name = trim(preg_replace('/\s+/u', ' ', preg_replace('/[\p{Cc}\p{Cf}]/u', '', $name) ?? '') ?? '');
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Escolhe um nome.']);
        }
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
