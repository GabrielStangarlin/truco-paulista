<?php

namespace App\Http\Controllers;

use App\Models\MatchPlayer;
use App\Models\User;
use App\Progression\ProgressionService;
use App\Ranking\RankingService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Tabela do ranking e perfil público de cada jogador. */
class RankingController extends Controller
{
    public function __construct(
        private readonly RankingService $ranking,
        private readonly ProgressionService $progression,
    ) {}

    public function index(Request $request): Response
    {
        $players = User::where('rated_matches', '>', 0)
            ->orderByDesc('rating')
            ->orderBy('id')
            ->limit(100)
            ->get(['id', 'name', 'rating', 'rated_matches']);

        $wins = MatchPlayer::whereIn('user_id', $players->pluck('id'))
            ->where('rated', true)
            ->where('won', true)
            ->selectRaw('user_id, count(*) as total')
            ->groupBy('user_id')
            ->pluck('total', 'user_id');

        $me = $request->user();

        return Inertia::render('Ranking', [
            'players' => $players->values()->map(fn (User $u, int $i) => [
                'position' => $i + 1,
                'id' => $u->id,
                'name' => $u->name,
                'rating' => $u->rating,
                'matches' => $u->rated_matches,
                'winRate' => (int) round(100 * ($wins[$u->id] ?? 0) / $u->rated_matches),
            ]),
            'me' => $me === null ? null : [
                'id' => $me->id,
                'position' => $this->ranking->position($me),
                'rating' => $me->rating,
            ],
        ]);
    }

    public function show(User $user): Response
    {
        $history = $user->matchSeats()
            ->with('match.seats')
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(function (MatchPlayer $seat) {
                $match = $seat->match;
                $others = $match->seats->where('seat', '!=', $seat->seat);
                $name = fn (MatchPlayer $p) => ['name' => $p->name, 'bot' => $p->is_bot, 'userId' => $p->user_id];
                $score = [$match->score_team_a, $match->score_team_b];
                $partner = $others->firstWhere('team', $seat->team);

                return [
                    'id' => $match->id,
                    'date' => $match->created_at->toIso8601String(),
                    'won' => $seat->won,
                    'score' => [$score[$seat->team], $score[1 - $seat->team]],
                    'partner' => $partner === null ? null : $name($partner),
                    'opponents' => $others->where('team', '!=', $seat->team)->values()->map($name),
                    'trucos' => $seat->trucos_called,
                    'ratingChange' => $seat->ratingChange(),
                    'xp' => $seat->xp,
                ];
            });

        return Inertia::render('Profile', [
            'player' => [
                'id' => $user->id,
                'name' => $user->name,
                'rating' => $user->rating,
                'ratingPeak' => $user->rating_peak,
                'position' => $this->ranking->position($user),
                'since' => $user->created_at->toIso8601String(),
                'level' => ProgressionService::levelInfo($user->xp),
            ],
            'achievements' => $this->progression->achievementsOf($user),
            'stats' => $this->ranking->stats($user),
            'history' => $history,
        ]);
    }
}
