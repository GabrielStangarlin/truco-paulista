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

        $limiter = 'truco:chat-limit:'.$room['code'].':'.$playerId;
        if (RateLimiter::tooManyAttempts($limiter, self::BURST)) {
            $wait = RateLimiter::availableIn($limiter);
            throw new TrucoException("Calma! Espera {$wait} s para mandar outra mensagem.");
        }
        RateLimiter::hit($limiter, self::BURST_SECONDS);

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

        return Str::limit($body, self::MAX_LENGTH, '…');
    }
}
