<?php

namespace App\Http\Middleware;

use App\Progression\ProgressionService;
use App\Push\PushNotifier;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'playerName' => fn () => $request->session()->get('player_name'),
            // Chave pública das notificações push (null = desligadas no servidor).
            'push' => fn () => ['publicKey' => PushNotifier::enabled() ? config('truco.push.public_key') : null],
            'auth' => fn () => [
                'user' => $request->user() === null ? null : [
                    ...$request->user()->only(['id', 'name', 'rating']),
                    // Nível, título e barra de XP para a barra do topo.
                    'level' => ProgressionService::levelInfo($request->user()->xp),
                ],
            ],
            'flash' => [
                'error' => fn () => $request->session()->get('error'),
                'success' => fn () => $request->session()->get('success'),
            ],
        ];
    }
}
