<?php

namespace App\Truco;

use App\Events\ChatMessageSent;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Conversa da mesa: mensagens curtas e reações com emoji.
 *
 * Fica numa chave própria do cache (e não dentro da sala) para não mexer na
 * versão da mesa nem disputar o bloqueio das jogadas. Cada mensagem é enviada
 * logo em tempo real; as últimas ficam guardadas para quem abre a mesa depois.
 */
class ChatService
{
    /** Quantas mensagens ficam guardadas por sala. */
    public const KEEP = 30;

    /** Tamanho máximo de uma mensagem escrita. */
    public const MAX_LENGTH = 120;

    /** Limite contra spam: no máximo X mensagens em Y segundos por jogador. */
    public const BURST = 5;

    public const BURST_SECONDS = 10;

    /** Quem bate no limite estas vezes seguidas fica calado durante MUTE_SECONDS. */
    public const STRIKES = 3;

    public const MUTE_SECONDS = 60;

    /** A mesma mensagem não pode ser repetida antes destes segundos. */
    public const REPEAT_SECONDS = 20;

    /** Letras ou sinais repetidos a mais ("kkkkkkkkkk") ficam com este máximo. */
    public const MAX_REPEAT = 6;

    /** Reações permitidas (os botões da mesa). */
    public const EMOJIS = ['👏', '😂', '😡', '😱', '🤔', '😎', '🔥', '🙏'];

    public function __construct(private readonly RoomService $rooms) {}

    private function store(): Repository
    {
        return Cache::store(config('truco.store'));
    }

    private function key(string $code): string
    {
        return 'truco:chat:'.strtoupper($code);
    }

    /** Últimas mensagens da sala, da mais antiga para a mais recente. */
    public function messages(string $code): array
    {
        return $this->store()->get($this->key($code), []);
    }

    /**
     * Envia uma mensagem ou reação. Só quem está sentado pode falar.
     *
     * @param  string  $kind  "text" ou "emoji"
     */
    public function send(string $code, string $playerId, string $kind, string $body): array
    {
        $room = $this->rooms->findOrFail($code);
        $seat = $this->rooms->seatOf($room, $playerId);
        if ($seat === null) {
            throw new TrucoException('Senta-te na mesa para falar.');
        }

        $body = $this->clean($kind, $body);
        $this->guardSpam($room['code'], $playerId, $kind, $body);

        $message = [
            'id' => (string) Str::ulid(),
            'seat' => $seat,
            'name' => $room['seats'][$seat]['name'],
            'kind' => $kind,
            'body' => $body,
            'at' => now()->getTimestamp(),
        ];

        // Bloqueio curto para duas mensagens ao mesmo tempo não se perderem.
        $this->store()->lock('truco:chat-lock:'.$room['code'], 5)->block(3, function () use ($room, $message) {
            $messages = [...$this->messages($room['code']), $message];
            $this->store()->put($this->key($room['code']), array_slice($messages, -self::KEEP), config('truco.room_ttl'));
        });

        // Se o tempo real falhar, a mensagem fica guardada e aparece na próxima atualização.
        rescue(fn () => event(new ChatMessageSent($room['code'], $message)));

        return $message;
    }

    /**
     * Anti-spam: limite de mensagens seguidas, castigo para quem insiste e
     * bloqueio de mensagens repetidas. As reações também contam para o limite.
     */
    private function guardSpam(string $code, string $playerId, string $kind, string $body): void
    {
        $key = 'truco:chat:'.$code.':'.$playerId;

        if (RateLimiter::tooManyAttempts($key.':mute', 1)) {
            $wait = RateLimiter::availableIn($key.':mute');
            throw new TrucoException("Estás calado por excesso de mensagens. Volta a falar daqui a {$wait} s.");
        }

        if (RateLimiter::tooManyAttempts($key.':burst', self::BURST)) {
            RateLimiter::hit($key.':strikes', self::MUTE_SECONDS * 2);
            if (RateLimiter::attempts($key.':strikes') >= self::STRIKES) {
                RateLimiter::clear($key.':strikes');
                RateLimiter::hit($key.':mute', self::MUTE_SECONDS);

                throw new TrucoException('Muitas mensagens seguidas: ficas sem falar durante '.self::MUTE_SECONDS.' s.');
            }

            $wait = RateLimiter::availableIn($key.':burst');
            throw new TrucoException("Calma! Espera {$wait} s para mandar outra mensagem.");
        }

        if ($kind === 'text') {
            $fingerprint = $key.':last';
            $last = $this->store()->get($fingerprint);
            $normalized = Str::lower(preg_replace('/[^\p{L}\p{N}]+/u', '', $body) ?? $body);
            if ($last === $normalized) {
                throw new TrucoException('Já mandaste essa mensagem. Diz outra coisa!');
            }
            $this->store()->put($fingerprint, $normalized, self::REPEAT_SECONDS);
        }

        RateLimiter::hit($key.':burst', self::BURST_SECONDS);
    }

    private function clean(string $kind, string $body): string
    {
        if ($kind === 'emoji') {
            if (! in_array($body, self::EMOJIS, true)) {
                throw new TrucoException('Reação desconhecida.');
            }

            return $body;
        }

        // Junta espaços seguidos e tira caracteres de controlo.
        $body = trim(preg_replace('/\s+/u', ' ', preg_replace('/[\p{Cc}\p{Cf}]/u', '', $body) ?? '') ?? '');
        if ($body === '') {
            throw new TrucoException('A mensagem está vazia.');
        }

        // Links não entram na conversa (evita publicidade e burlas).
        if (preg_match('~(https?://|www\.|\b[\w-]+\.(com|net|org|pt|br|io|xyz|ly|gg|me)\b)~iu', $body)) {
            throw new TrucoException('Não é possível enviar links na conversa.');
        }

        // "kkkkkkkkkkkk" passa a "kkkkkk"; "!!!!!!!!!" passa a "!!!!!!".
        $max = self::MAX_REPEAT;
        $body = preg_replace('/(.)\1{'.$max.',}/u', str_repeat('$1', $max), $body) ?? $body;

        return Str::limit($body, self::MAX_LENGTH, '…');
    }
}
