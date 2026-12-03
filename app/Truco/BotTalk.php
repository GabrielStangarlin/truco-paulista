<?php

namespace App\Truco;

use Random\Randomizer;

/**
 * Falas dos bots: frases pré-definidas (config/truco_falas.php), sem IA.
 *
 * Depois de cada jogada olha para o que mudou na mesa (pedido de truco,
 * corrida, vaza, fim de mão ou de partida) e decide se algum bot diz alguma
 * coisa. Cada momento tem uma probabilidade, para os bots não falarem sempre,
 * e só fala um bot de cada vez. O controlo de pausa entre falas fica no
 * RoomService, que guarda o estado no cache.
 *
 * As frases só levam nomes e o nome do pedido: nunca cartas.
 */
final class BotTalk
{
    /** Probabilidade (em %) de cada momento dar fala. */
    public const CHANCES = [
        'pede' => 75,
        'pediram' => 35,
        'aceita' => 40,
        'corre' => 40,
        'correram' => 70,
        'vaza' => 25,
        'mao_ganha' => 55,
        'mao_perdida' => 35,
        'onze_joga' => 70,
        'onze_corre' => 70,
        'partida_ganha' => 100,
        'partida_perdida' => 100,
    ];

    /** Momentos que falam mesmo durante a pausa entre falas. */
    public const ALWAYS = ['partida_ganha', 'partida_perdida'];

    /**
     * @param  array<string, array{name:string, label:string, lines:array<string, list<string>>}>|null  $personas
     */
    public function __construct(
        private readonly Randomizer $random = new Randomizer,
        private readonly ?array $personas = null,
    ) {}

    /** @return array<string, array{name:string, label:string, lines:array<string, list<string>>}> */
    public function personas(): array
    {
        return $this->personas ?? config('truco_falas', []);
    }

    /**
     * Escolhe personalidades diferentes, ao calhas, para os lugares de bot.
     *
     * @return list<string>
     */
    public function pickPersonas(int $count): array
    {
        $keys = $this->random->shuffleArray(array_keys($this->personas()));

        $picked = [];
        for ($i = 0; $i < $count; $i++) {
            $picked[] = $keys[$i % max(count($keys), 1)] ?? 'provocador';
        }

        return $picked;
    }

    /**
     * Nome ao calhas para um bot desta personalidade, evitando os nomes já
     * usados na mesa.
     *
     * @param  list<string>  $taken
     */
    public function pickName(string $persona, array $taken = []): string
    {
        $config = $this->personas()[$persona] ?? [];
        $names = $config['names'] ?? [];
        if (isset($config['name'])) {
            $names[] = $config['name'];
        }

        $free = array_values(array_diff(array_unique($names), $taken));
        if ($free === []) {
            return $config['name'] ?? 'Bot';
        }

        return $free[$this->random->getInt(0, count($free) - 1)];
    }

    /** Estilo de jogo de uma personalidade (sem estilo: equilibrado). */
    public function styleOf(?string $persona): BotStyle
    {
        $style = $this->personas()[$persona]['style'] ?? null;

        return BotStyle::tryFrom((string) $style) ?? BotStyle::Equilibrado;
    }

    /** Personalidade de um lugar de bot (mesas antigas: pelo nome ou pelo lugar). */
    public function personaOf(array $seats, int $seat): ?string
    {
        $player = $seats[$seat] ?? null;
        if ($player === null || empty($player['bot'])) {
            return null; // humanos (mesmo ausentes, com bot a jogar por eles) não falam
        }

        $personas = $this->personas();
        if (isset($player['persona'], $personas[$player['persona']])) {
            return $player['persona'];
        }
        foreach ($personas as $key => $persona) {
            if ($persona['name'] === $player['name'] || in_array($player['name'], $persona['names'] ?? [], true)) {
                return $key;
            }
        }

        $keys = array_keys($personas);

        return $keys === [] ? null : $keys[$seat % count($keys)];
    }

    /**
     * Fala de um bot depois de uma jogada, ou null se ninguém fala.
     *
     * @param  array  $before  jogo antes da jogada (TrucoGame::toArray)
     * @param  array  $after  jogo depois da jogada
     * @param  array  $seats  lugares da sala
     * @param  list<string>  $recent  modelos de frase ditos há pouco, para não repetir
     * @param  bool  $quiet  em pausa: só falam os momentos de ALWAYS
     * @return array{seat:int, moment:string, template:string, body:string}|null
     */
    public function react(array $before, array $after, int $actor, string $action, array $seats, array $recent = [], bool $quiet = false): ?array
    {
        foreach ($this->candidates($before, $after, $actor, $action, $seats) as [$seat, $moment, $context]) {
            if ($quiet && ! in_array($moment, self::ALWAYS, true)) {
                continue;
            }
            if (! $this->chance(self::CHANCES[$moment] ?? 0)) {
                continue;
            }

            $template = $this->template($this->personaOf($seats, $seat), $moment, $recent);
            if ($template !== null) {
                return [
                    'seat' => $seat,
                    'moment' => $moment,
                    'template' => $template,
                    'body' => self::fill($template, $context),
                ];
            }
        }

        return null;
    }

    /**
     * Quem pode falar e sobre quê, pela ordem de preferência.
     *
     * @return list<array{0:int, 1:string, 2:array<string,string>}>
     */
    private function candidates(array $before, array $after, int $actor, string $action, array $seats): array
    {
        $bots = $this->random->shuffleArray(array_values(array_filter(
            array_keys($seats),
            fn ($s) => $this->personaOf($seats, $s) !== null,
        )));
        if ($bots === []) {
            return [];
        }

        $isBot = in_array($actor, $bots, true);
        $actorTeam = TrucoGame::team($actor);
        $alvo = ['alvo' => self::shortName($seats[$actor]['name'] ?? '')];

        // Fim da partida passa à frente de tudo.
        if ($after['status'] === 'finished' && $before['status'] !== 'finished') {
            return array_map(fn ($s) => [
                $s,
                TrucoGame::team($s) === $after['winnerTeam'] ? 'partida_ganha' : 'partida_perdida',
                [],
            ], $bots);
        }

        $list = [];
        switch ($action) {
            case 'truco':
            case 'raise':
                $to = $after['hand']['pending']['to'] ?? null;
                if ($isBot) {
                    $list[] = [$actor, 'pede', ['pedido' => mb_strtoupper(TrucoGame::RAISE_NAMES[$to] ?? 'truco')]];
                }
                foreach ($bots as $s) {
                    if (TrucoGame::team($s) !== $actorTeam) {
                        $list[] = [$s, 'pediram', $alvo];
                    }
                }
                break;

            case 'accept':
                if ($isBot) {
                    $list[] = [$actor, 'aceita', []];
                }
                break;

            case 'run':
                // Quem pediu goza primeiro; se não houver bot desse lado, quem correu desculpa-se.
                foreach ($bots as $s) {
                    if (TrucoGame::team($s) !== $actorTeam) {
                        $list[] = [$s, 'correram', $alvo];
                    }
                }
                if ($isBot) {
                    $list[] = [$actor, 'corre', []];
                }
                break;

            case 'eleven_play':
            case 'eleven_run':
                if ($isBot) {
                    $list[] = [$actor, $action === 'eleven_play' ? 'onze_joga' : 'onze_corre', []];
                }
                break;

            case 'play':
            case 'cover':
                $list = $this->afterCard($before, $after, $bots);
                break;
        }

        return $list;
    }

    /**
     * Depois de uma carta: fim de mão que valia truco ou mais, ou vaza ganha.
     *
     * @param  list<int>  $bots
     * @return list<array{0:int, 1:string, 2:array<string,string>}>
     */
    private function afterCard(array $before, array $after, array $bots): array
    {
        $handEnded = $after['handNumber'] !== $before['handNumber'];

        if ($handEnded) {
            $last = $after['lastHand'];
            $rounds = $last['rounds'] ?? [];
            if ($last === null || $last['winnerTeam'] === null) {
                return [];
            }

            $list = [];
            if ($last['points'] >= 3) {
                foreach ($bots as $s) {
                    if (TrucoGame::team($s) === $last['winnerTeam']) {
                        $list[] = [$s, 'mao_ganha', []];
                    }
                }
                foreach ($bots as $s) {
                    if (TrucoGame::team($s) !== $last['winnerTeam']) {
                        $list[] = [$s, 'mao_perdida', []];
                    }
                }

                return $list;
            }

            // Mão de 1 ponto: quem fez a última vaza pode gabar-se.
            $winnerSeat = $rounds === [] ? null : ($rounds[count($rounds) - 1]['winnerSeat'] ?? null);

            return $winnerSeat !== null && in_array($winnerSeat, $bots, true) ? [[$winnerSeat, 'vaza', []]] : [];
        }

        $rounds = $after['hand']['rounds'];
        if (count($rounds) > count($before['hand']['rounds'])) {
            $winnerSeat = $rounds[count($rounds) - 1]['winnerSeat'] ?? null;
            if ($winnerSeat !== null && in_array($winnerSeat, $bots, true)) {
                return [[$winnerSeat, 'vaza', []]];
            }
        }

        return [];
    }

    /**
     * Uma frase (ainda com marcadores) da personalidade para o momento,
     * evitando as ditas há pouco.
     *
     * @param  list<string>  $recent  modelos usados há pouco
     */
    public function template(?string $persona, string $moment, array $recent = []): ?string
    {
        $lines = $this->personas()[$persona]['lines'][$moment] ?? [];
        if ($lines === []) {
            return null;
        }

        $fresh = array_values(array_filter($lines, fn ($l) => ! in_array($l, $recent, true)));
        $pool = $fresh === [] ? $lines : $fresh;

        return $pool[$this->random->getInt(0, count($pool) - 1)];
    }

    /**
     * Troca os marcadores {pedido} e {alvo} pelos valores.
     *
     * @param  array<string,string>  $context
     */
    public static function fill(string $template, array $context): string
    {
        $replace = [];
        foreach ($context as $key => $value) {
            $replace['{'.$key.'}'] = $value;
        }

        return strtr($template, $replace);
    }

    /** "Bot Zé" fica "Zé"; nomes de pessoas ficam iguais. */
    public static function shortName(string $name): string
    {
        return preg_replace('/^Bot\s+/u', '', $name) ?? $name;
    }

    private function chance(int $percent): bool
    {
        return $percent >= 100 || ($percent > 0 && $this->random->getInt(1, 100) <= $percent);
    }
}
