<?php

namespace App\Truco\Tutorial;

use App\Truco\Card;
use App\Truco\TrucoException;
use App\Truco\TrucoGame;

/**
 * Corre as lições do tutorial com o motor verdadeiro (TrucoGame).
 *
 * O estado de uma lição é um array simples que o controlador guarda na
 * sessão (funciona para convidados, sem sala, sem tempo real e sem fila).
 * Os bots não pensam: fazem as jogadas do guião, uma por pedido, para o
 * jogador as ver acontecer uma a uma.
 */
final class TutorialService
{
    /** O jogador está sempre no lugar 0. */
    public const SEAT = 0;

    public function start(int $number): array
    {
        $lesson = $this->lesson($number);

        // Dá o lugar 3 para o jogador (lugar 0) ser o primeiro a jogar.
        $game = new TrucoGame(seed: 1, dealer: 3);
        $game->score = $lesson['score'] ?? [0, 0];
        $game->dealHand(self::deck($lesson));

        return ['lesson' => $number, 'step' => 0, 'applied' => false, 'game' => $game->toArray()];
    }

    /** Baralho na ordem em que o TrucoGame dá as cartas a partir do lugar 0, com a vira no fim. */
    public static function deck(array $lesson): array
    {
        return [...$lesson['hands'][0], ...$lesson['hands'][1], ...$lesson['hands'][2], ...$lesson['hands'][3], $lesson['vira']];
    }

    public function isDone(array $state): bool
    {
        return $state['step'] >= count($this->lesson($state['lesson'])['steps']);
    }

    /**
     * "Continuar": avança uma explicação ou faz a jogada do bot seguinte.
     */
    public function advance(array $state): array
    {
        $step = $this->currentStep($state);

        if ($step === null) {
            return $state;
        }

        if (isset($step['you'])) {
            throw new TrucoException('Faz primeiro a jogada indicada.');
        }

        if (isset($step['bot']) && ! $state['applied']) {
            $game = TrucoGame::fromArray($state['game']);
            $game->apply($step['bot'], $step['do'], $step['card'] ?? null);
            $state['game'] = $game->toArray();

            // Com explicação, a jogada fica na mesa à espera de "Continuar".
            if (isset($step['say'])) {
                $state['applied'] = true;

                return $state;
            }
        }

        $state['step']++;
        $state['applied'] = false;

        return $state;
    }

    /**
     * Jogada do jogador. Só aceita a que o guião pede, com uma explicação
     * se escolher outra.
     */
    public function act(array $state, string $action, ?string $card = null): array
    {
        $step = $this->currentStep($state);

        if ($step === null || ! isset($step['you'])) {
            throw new TrucoException('Agora não é a tua vez. Carrega em Continuar.');
        }

        $expected = $step['card'] ?? null;
        if ($action !== $step['you'] || ($expected !== null && $card !== $expected)) {
            throw new TrucoException('Nesta lição, '.self::instruction($step).'.');
        }

        $game = TrucoGame::fromArray($state['game']);
        $game->apply(self::SEAT, $action, $card);
        $state['game'] = $game->toArray();
        $state['step']++;
        $state['applied'] = false;

        return $state;
    }

    /** O que o jogador tem de fazer, dito por extenso (para os avisos). */
    public static function instruction(array $step): string
    {
        $card = isset($step['card']) ? self::cardName($step['card']) : null;

        return match ($step['you']) {
            'play' => "joga o {$card}",
            'cover' => "joga o {$card} coberto",
            'truco' => 'pede truco',
            'accept' => 'aceita o pedido',
            'run' => 'corre',
            'raise' => 'aumenta a aposta',
            'eleven_play' => 'escolhe jogar a mão de onze',
            'eleven_run' => 'corre da mão de onze',
            default => 'segue a indicação',
        };
    }

    public static function cardName(string $code): string
    {
        $card = Card::fromCode($code);
        $ranks = ['Q' => 'dama', 'J' => 'valete', 'K' => 'rei', 'A' => 'ás'];

        return ($ranks[$card->rank] ?? $card->rank).' de '.Card::SUIT_NAMES[$card->suit];
    }

    // ------------------------------------------------------------------
    // Vista para a interface
    // ------------------------------------------------------------------

    /**
     * O que o jogador vê. Tal como nas salas, as cartas dos bots nunca são
     * enviadas (só as do parceiro na mão de onze).
     */
    public function view(array $state, string $playerName): array
    {
        $number = $state['lesson'];
        $lesson = $this->lesson($number);
        $steps = $lesson['steps'];
        $step = $this->currentStep($state);
        $g = $state['game'];
        $h = $g['hand'];
        $game = TrucoGame::fromArray($g);
        $last = $g['lastHand'];

        $waiting = match (true) {
            $step === null => 'done',
            isset($step['you']) => 'action',
            isset($step['bot']) && ! $state['applied'] => 'auto',
            default => 'continue',
        };

        // Cada lição é uma só mão. Quando acaba, o motor já deu a seguinte
        // (cartas ao acaso): mostra-se a mão que acabou, não a nova.
        $ended = $last !== null;
        $rounds = $ended ? $last['rounds'] : $h['rounds'];
        $partnerVisible = ! $ended && $h['eleven'] !== null && $h['eleven']['team'] === TrucoGame::team(self::SEAT);

        return [
            'lesson' => [
                'number' => $number,
                'title' => $lesson['title'],
                'icon' => $lesson['icon'],
                'total' => TutorialLessons::count(),
                'next' => $number < TutorialLessons::count() ? $number + 1 : null,
            ],
            'step' => [
                'index' => min($state['step'], count($steps)),
                'total' => count($steps),
                // Na jogada de um bot ainda por fazer, o texto só aparece depois de ela acontecer.
                'say' => $waiting === 'auto' ? null : ($step['say'] ?? null),
                'mark' => $waiting === 'auto' ? null : ($step['mark'] ?? null),
                'waiting' => $waiting,
                'action' => $waiting === 'action' ? $step['you'] : null,
                'card' => $waiting === 'action' ? ($step['card'] ?? null) : null,
            ],
            'seats' => [
                self::SEAT => $playerName,
                ...TutorialLessons::NAMES,
            ],
            'game' => [
                'status' => $g['status'],
                'ended' => $ended,
                'score' => $g['score'],
                'winnerTeam' => $g['winnerTeam'],
                'vira' => $ended ? $last['vira'] : $h['vira'],
                'manilha' => Card::manilhaFor($ended ? $last['vira'] : $h['vira']),
                'value' => $ended ? max(1, $last['points']) : $h['value'],
                'turn' => $ended ? null : $h['turn'],
                'actingSeats' => $ended ? [] : $game->actingSeats(),
                'table' => $ended ? $this->endTable($last) : $h['table'],
                'rounds' => array_map(fn ($r) => ['winnerTeam' => $r['winnerTeam']], $rounds),
                'lastRound' => $ended || $rounds === [] ? null : [
                    'winnerSeat' => end($rounds)['winnerSeat'],
                    'winnerTeam' => end($rounds)['winnerTeam'],
                    'plays' => end($rounds)['plays'],
                ],
                'pending' => $ended ? null : $h['pending'],
                'eleven' => $ended ? null : $h['eleven'],
                'cardCounts' => $ended ? [0, 0, 0, 0] : array_map('count', $h['hands']),
                'myCards' => $ended ? [] : array_values($h['hands'][self::SEAT]),
                'partnerCards' => $partnerVisible ? array_values($h['hands'][2]) : null,
                'nextRaise' => TrucoGame::RAISE_NAMES[$h['pending']['to'] ?? $game->nextValue($h['value'])] ?? null,
                'counterRaise' => $h['pending'] && $h['pending']['to'] < TrucoGame::TARGET
                    ? TrucoGame::RAISE_NAMES[$game->nextValue($h['pending']['to'])]
                    : null,
                'lastHand' => $ended ? [
                    'winnerTeam' => $last['winnerTeam'],
                    'points' => $last['points'],
                    'reason' => $last['reason'],
                ] : null,
            ],
        ];
    }

    /** Mesa no fim da mão: a vaza a meio (se correram) ou a última vaza jogada. */
    private function endTable(array $last): array
    {
        if ($last['table'] !== []) {
            return $last['table'];
        }

        return $last['rounds'] === [] ? [] : end($last['rounds'])['plays'];
    }

    // ------------------------------------------------------------------

    private function lesson(int $number): array
    {
        return TutorialLessons::find($number) ?? throw new TrucoException('Lição não encontrada.');
    }

    private function currentStep(array $state): ?array
    {
        return $this->lesson($state['lesson'])['steps'][$state['step']] ?? null;
    }
}
