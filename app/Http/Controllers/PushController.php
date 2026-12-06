<?php

namespace App\Http\Controllers;

use App\Jobs\SendPushNotification;
use App\Models\PushSubscription;
use App\Push\PushNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Ligar e desligar as notificações push deste aparelho. O browser só chega
 * aqui depois de o jogador carregar no botão e aceitar o pedido de permissão.
 */
class PushController extends Controller
{
    /** Máximo de aparelhos por jogador (telemóvel, computador, tablet...). */
    private const MAX_DEVICES = 10;

    public function store(Request $request): JsonResponse
    {
        abort_unless(PushNotifier::enabled(), 404);

        $data = $request->validate([
            'endpoint' => ['required', 'string', 'url:https', 'max:1000'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'contentEncoding' => ['nullable', 'in:aes128gcm,aesgcm'],
            // true quando o jogador acabou de ligar (recebe um aviso de teste).
            'welcome' => ['nullable', 'boolean'],
        ]);

        // Só endereços dos serviços de push dos browsers: o servidor nunca
        // faz pedidos para sítios escolhidos por quem está do outro lado.
        if (! $this->allowedEndpoint($data['endpoint'])) {
            return response()->json(['message' => 'Serviço de notificações não suportado.'], 422);
        }

        $playerId = $request->session()->get('player_id');
        $subscription = PushSubscription::updateOrCreate(
            ['endpoint_hash' => PushSubscription::hashEndpoint($data['endpoint'])],
            [
                'endpoint' => $data['endpoint'],
                'player_id' => $playerId,
                'user_id' => $request->user()?->id,
                'public_key' => $data['keys']['p256dh'],
                'auth_token' => $data['keys']['auth'],
                'content_encoding' => $data['contentEncoding'] ?? 'aes128gcm',
            ],
        );

        // Aparelhos a mais: ficam os mais recentes.
        $old = PushSubscription::where('player_id', $playerId)->latest('updated_at')->latest('id')->skip(self::MAX_DEVICES)->take(100)->pluck('id');
        if ($old->isNotEmpty()) {
            PushSubscription::whereIn('id', $old)->delete();
        }

        if ($request->boolean('welcome')) {
            SendPushNotification::dispatch($playerId, [
                'title' => 'Notificações ligadas ✅',
                'body' => 'Vamos avisar-te quando for a tua vez ou quando encontrarmos partida.',
                'url' => '/',
                'tag' => 'boas-vindas',
            ], 300);
        }

        return response()->json(['ok' => true, 'created' => $subscription->wasRecentlyCreated]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:1000']]);

        PushSubscription::where('endpoint_hash', PushSubscription::hashEndpoint($data['endpoint']))
            ->where('player_id', $request->session()->get('player_id'))
            ->delete();

        return response()->json(['ok' => true]);
    }

    private function allowedEndpoint(string $endpoint): bool
    {
        $host = strtolower((string) parse_url($endpoint, PHP_URL_HOST));
        foreach (config('truco.push.hosts') as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                return true;
            }
        }

        return false;
    }
}
