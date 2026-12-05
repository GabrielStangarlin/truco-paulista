<?php

namespace App\Http\Controllers;

use App\Progression\ProgressionService;
use App\Truco\TrucoException;
use App\Truco\Tutorial\TutorialLessons;
use App\Truco\Tutorial\TutorialService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Modo tutorial ("Aprender a jogar"). Funciona para convidados: a lição em
 * curso e as lições acabadas ficam na sessão. Contas ganham uma conquista
 * quando acabam todas.
 */
class TutorialController extends Controller
{
    private const STATE = 'tutorial.state';

    private const DONE = 'tutorial.done';

    public function __construct(
        private readonly TutorialService $tutorial,
        private readonly ProgressionService $progression,
    ) {}

    public function index(Request $request): Response
    {
        $done = $this->done($request);
        // Quem acabou como convidado e depois criou conta recebe a conquista aqui.
        $achievement = $this->reward($request);

        return Inertia::render('Tutorial/Index', [
            'achievement' => $achievement,
            'lessons' => collect(TutorialLessons::all())->map(fn ($l, $n) => [
                'number' => $n,
                'title' => $l['title'],
                'summary' => $l['summary'],
                'icon' => $l['icon'],
                'done' => in_array($n, $done, true),
            ])->values(),
        ]);
    }

    /** Abre uma lição: continua a que estava a meio ou começa do início. */
    public function show(Request $request, int $lesson): Response
    {
        $this->ensureLesson($lesson);
        $state = $request->session()->get(self::STATE);

        if (($state['lesson'] ?? null) !== $lesson || $this->tutorial->isDone($state)) {
            $state = $this->tutorial->start($lesson);
            $request->session()->put(self::STATE, $state);
        }

        return Inertia::render('Tutorial/Lesson', [
            'initialState' => $this->tutorial->view($state, $this->playerName($request)),
        ]);
    }

    public function restart(Request $request, int $lesson): JsonResponse
    {
        $this->ensureLesson($lesson);
        $state = $this->tutorial->start($lesson);
        $request->session()->put(self::STATE, $state);

        return response()->json($this->tutorial->view($state, $this->playerName($request)));
    }

    public function advance(Request $request, int $lesson): JsonResponse
    {
        return $this->change($request, $lesson, fn (array $state) => $this->tutorial->advance($state));
    }

    public function action(Request $request, int $lesson): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['play', 'cover', 'truco', 'accept', 'run', 'raise', 'eleven_play', 'eleven_run'])],
            'card' => ['nullable', 'string', 'max:3'],
        ]);

        return $this->change($request, $lesson, fn (array $state) => $this->tutorial->act($state, $data['action'], $data['card'] ?? null));
    }

    private function change(Request $request, int $lesson, callable $change): JsonResponse
    {
        $this->ensureLesson($lesson);
        $state = $request->session()->get(self::STATE);

        if (($state['lesson'] ?? null) !== $lesson) {
            return response()->json(['message' => 'Esta lição já não está aberta. Recarrega a página.'], 409);
        }

        $wasDone = $this->tutorial->isDone($state);
        try {
            $state = $change($state);
        } catch (TrucoException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $request->session()->put(self::STATE, $state);

        $reward = null;
        if (! $wasDone && $this->tutorial->isDone($state)) {
            $done = array_values(array_unique([...$this->done($request), $lesson]));
            sort($done);
            $request->session()->put(self::DONE, $done);
            $reward = $this->reward($request);
        }

        return response()->json([
            ...$this->tutorial->view($state, $this->playerName($request)),
            'completed' => count($this->done($request)),
            'achievement' => $reward,
        ]);
    }

    /** @return list<int> */
    private function done(Request $request): array
    {
        return array_values(array_filter(
            (array) $request->session()->get(self::DONE, []),
            fn ($n) => is_int($n) && TutorialLessons::find($n) !== null,
        ));
    }

    /** Conquista "Aluno aplicado" para contas que acabaram todas as lições. */
    private function reward(Request $request): ?array
    {
        $user = $request->user();
        if ($user === null || count($this->done($request)) < TutorialLessons::count()) {
            return null;
        }

        return $this->progression->unlockTutorial($user);
    }

    private function playerName(Request $request): string
    {
        return $request->user()?->name ?? $request->session()->get('player_name') ?? 'Tu';
    }

    private function ensureLesson(int $lesson): void
    {
        if (TutorialLessons::find($lesson) === null) {
            throw new NotFoundHttpException;
        }
    }
}
