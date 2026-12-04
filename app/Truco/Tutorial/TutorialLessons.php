<?php

namespace App\Truco\Tutorial;

/**
 * Lições do modo tutorial. Cada lição é uma só mão com as cartas fixas e um
 * guião: o jogador está sempre no lugar 0 (parceiro no lugar 2) e os bots
 * fazem exatamente as jogadas escritas aqui.
 *
 * Passos do guião:
 * - ['say' => texto]: explicação; o jogador carrega em "Continuar".
 * - ['you' => ação, 'card' => carta, 'say' => texto]: o jogador tem de fazer
 *   esta jogada (ações do TrucoGame: play, cover, truco, accept, run, raise,
 *   eleven_play, eleven_run).
 * - ['bot' => lugar, 'do' => ação, 'card' => carta, 'say' => texto opcional]:
 *   jogada automática de um bot. Com texto, a explicação fica à espera de
 *   "Continuar".
 * - 'mark' (opcional em qualquer passo) destaca uma parte da mesa:
 *   vira, hand, table, score, value, partner, truco, rounds.
 *
 * Os testes (TutorialTest) jogam todas as lições até ao fim com o motor
 * verdadeiro, por isso um guião impossível falha logo.
 */
final class TutorialLessons
{
    /** Nomes dos bots do tutorial, por lugar. */
    public const NAMES = [1 => 'Rita', 2 => 'Zé', 3 => 'Tó'];

    /** @return array<int, array> lições numeradas a partir de 1 */
    public static function all(): array
    {
        $lessons = [
            self::cartas(),
            self::manilhas(),
            self::truco(),
            self::correr(),
            self::seis(),
            self::maoDeOnze(),
        ];

        return array_combine(range(1, count($lessons)), $lessons);
    }

    public static function find(int $number): ?array
    {
        return self::all()[$number] ?? null;
    }

    public static function count(): int
    {
        return count(self::all());
    }

    // ------------------------------------------------------------------
    // 1. Cartas e vazas
    // ------------------------------------------------------------------

    private static function cartas(): array
    {
        return [
            'title' => 'Cartas e vazas',
            'summary' => 'A força das cartas e como se ganha uma mão.',
            'icon' => '🃏',
            'vira' => 'Qo',
            'hands' => [
                0 => ['3c', 'Kp', '5o'],
                1 => ['2e', '6c', '4e'],
                2 => ['Ae', '7o', 'Qe'],
                3 => ['Ke', '5c', '6p'],
            ],
            'steps' => [
                ['say' => 'Bem-vindo ao truco paulista! Jogas em equipa com o Zé, que está à tua frente. A Rita e o Tó são os adversários.', 'mark' => 'partner'],
                ['say' => 'O baralho tem 40 cartas (não há 8, 9 nem 10). Cada jogador recebe 3 cartas. Estas são as tuas.', 'mark' => 'hand'],
                ['say' => 'Da mais fraca para a mais forte: 4, 5, 6, 7, Q (dama), J (valete), K (rei), Ás, 2 e 3. Sim: o 3 é a carta comum mais forte!', 'mark' => 'hand'],
                ['say' => 'Cada mão tem até 3 rodadas, a que chamamos vazas. Em cada vaza todos jogam uma carta e a mais forte ganha. A equipa que fizer 2 vazas ganha a mão.', 'mark' => 'rounds'],
                ['you' => 'play', 'card' => '3c', 'say' => 'És o primeiro a jogar. Começa forte: joga o 3 de copas.'],
                ['bot' => 1, 'do' => 'play', 'card' => '2e'],
                ['bot' => 2, 'do' => 'play', 'card' => '7o', 'say' => 'O Zé jogou um 7. Como a tua carta já está a ganhar, ele guarda as cartas boas para depois.'],
                ['bot' => 3, 'do' => 'play', 'card' => 'Ke'],
                ['say' => 'O teu 3 foi a carta mais forte: a vaza é nossa! Quem ganha a vaza começa a seguinte.', 'mark' => 'rounds'],
                ['you' => 'play', 'card' => 'Kp', 'say' => 'Joga o rei de paus.'],
                ['bot' => 1, 'do' => 'play', 'card' => '6c'],
                ['bot' => 2, 'do' => 'play', 'card' => 'Ae', 'say' => 'O Zé jogou um Ás, mais forte do que o teu rei. A vaza vai para o Zé, que é da tua equipa.'],
                ['bot' => 3, 'do' => 'play', 'card' => '5c'],
                ['say' => 'Fizemos 2 vazas, por isso ganhámos a mão sem precisar da terceira. Uma mão normal vale 1 ponto e a partida acaba aos 12.', 'mark' => 'score'],
            ],
        ];
    }

    // ------------------------------------------------------------------
    // 2. Vira e manilhas
    // ------------------------------------------------------------------

    private static function manilhas(): array
    {
        return [
            'title' => 'Vira e manilhas',
            'summary' => 'As cartas mais fortes mudam em cada mão.',
            'icon' => '⭐',
            'vira' => '7o',
            'hands' => [
                0 => ['Qc', '3e', '4o'],
                1 => ['Qe', '2c', '5p'],
                2 => ['Qp', 'Kc', '6o'],
                3 => ['3o', '7c', 'Jp'],
            ],
            'steps' => [
                ['say' => 'Depois de dar as cartas, vira-se uma carta para cima no meio da mesa: é a vira. Nesta mão saiu um 7.', 'mark' => 'vira'],
                ['say' => 'A carta seguinte à vira passa a ser a manilha. A seguir ao 7 vem a Q (dama), por isso as damas são as manilhas desta mão. Se a vira for um 3, a manilha é o 4.', 'mark' => 'vira'],
                ['say' => 'As 4 manilhas ganham a qualquer carta comum, até ao 3. Entre elas, ganha o naipe: ouros ♦ < espadas ♠ < copas ♥ < paus ♣. A manilha de paus chama-se zap e é a carta mais forte do jogo.', 'mark' => 'hand'],
                ['say' => 'Tens a dama de copas, uma manilha (tem a marca M). Vamos guardá-la para mais tarde.', 'mark' => 'hand'],
                ['you' => 'play', 'card' => '3e', 'say' => 'Joga o 3 de espadas.'],
                ['bot' => 1, 'do' => 'play', 'card' => 'Qe', 'say' => 'A Rita jogou a dama de espadas, uma manilha. Ganha ao teu 3, mesmo sendo uma dama!'],
                ['bot' => 2, 'do' => 'play', 'card' => '6o'],
                ['bot' => 3, 'do' => 'play', 'card' => '3o'],
                ['say' => 'Esta vaza foi deles. Se as duas cartas mais fortes forem de equipas diferentes e iguais (por exemplo, dois 3), a vaza empata: diz-se que "cangou".', 'mark' => 'rounds'],
                ['bot' => 1, 'do' => 'play', 'card' => '2c'],
                ['bot' => 2, 'do' => 'play', 'card' => 'Kc'],
                ['bot' => 3, 'do' => 'play', 'card' => '7c'],
                ['you' => 'play', 'card' => 'Qc', 'say' => 'Agora é a hora da tua manilha: joga a dama de copas.'],
                ['say' => 'Ganhaste a vaza! Está 1 a 1, por isso a terceira vaza decide a mão.', 'mark' => 'rounds'],
                ['you' => 'play', 'card' => '4o', 'say' => 'Só te resta o 4 de ouros. Joga-o e confia no Zé.'],
                ['bot' => 1, 'do' => 'play', 'card' => '5p'],
                ['bot' => 2, 'do' => 'play', 'card' => 'Qp', 'say' => 'O Zé tinha o zap (dama de paus), a carta mais forte de todas!'],
                ['bot' => 3, 'do' => 'play', 'card' => 'Jp'],
                ['say' => 'A terceira vaza é nossa e a mão também. Lembra-te: olha sempre para a vira antes de jogar.', 'mark' => 'score'],
            ],
        ];
    }

    // ------------------------------------------------------------------
    // 3. Pedir truco e jogar coberta
    // ------------------------------------------------------------------

    private static function truco(): array
    {
        return [
            'title' => 'Pedir truco',
            'summary' => 'Fazer a mão valer 3 pontos e jogar uma carta coberta.',
            'icon' => '📣',
            'vira' => '4c',
            'hands' => [
                0 => ['5c', '3p', '6e'],
                1 => ['2o', 'Ae', '7p'],
                2 => ['Ko', 'Jc', '4o'],
                3 => ['3c', 'Qo', '6o'],
            ],
            'steps' => [
                ['say' => 'A vira é um 4, por isso as manilhas são os 5. Tens o 5 de copas (manilha) e um 3: é uma mão forte!', 'mark' => 'hand'],
                ['say' => 'Com uma mão forte podes pedir truco: se os adversários aceitarem, a mão passa a valer 3 pontos em vez de 1.', 'mark' => 'value'],
                ['you' => 'truco', 'say' => 'Carrega em TRUCO! Podes pedir na tua vez, antes de jogar a carta.', 'mark' => 'truco'],
                ['bot' => 1, 'do' => 'accept', 'say' => 'A Rita aceitou. Agora a mão vale 3 pontos.', 'mark' => 'value'],
                ['you' => 'play', 'card' => '5c', 'say' => 'Joga a tua manilha, o 5 de copas.'],
                ['bot' => 1, 'do' => 'play', 'card' => 'Ae'],
                ['bot' => 2, 'do' => 'play', 'card' => '4o'],
                ['bot' => 3, 'do' => 'play', 'card' => '3c'],
                ['say' => 'Primeira vaza nossa! Se fizermos mais uma, ganhamos. E se a terceira vaza empatar, ganha quem fez a primeira.', 'mark' => 'rounds'],
                ['say' => 'A partir da segunda vaza podes jogar uma carta coberta (virada para baixo). Perde para qualquer carta, mas os adversários não a veem. Serve para esconder o jogo.', 'mark' => 'hand'],
                ['you' => 'cover', 'card' => '6e', 'say' => 'O teu 6 não ganharia nada. Carrega em "Jogar coberta" e escolhe o 6 de espadas. Assim guardas o 3 para a última vaza.'],
                ['bot' => 1, 'do' => 'play', 'card' => '2o'],
                ['bot' => 2, 'do' => 'play', 'card' => 'Jc'],
                ['bot' => 3, 'do' => 'play', 'card' => 'Qo'],
                ['say' => 'A Rita fez esta vaza com o 2. Está 1 a 1 e vamos à terceira.', 'mark' => 'rounds'],
                ['bot' => 1, 'do' => 'play', 'card' => '7p'],
                ['bot' => 2, 'do' => 'play', 'card' => 'Ko'],
                ['bot' => 3, 'do' => 'play', 'card' => '6o'],
                ['you' => 'play', 'card' => '3p', 'say' => 'Fecha a mão com o 3 de paus.'],
                ['say' => 'Ganhámos a mão com truco: 3 pontos para nós! Pedir truco com boas cartas é a forma mais rápida de chegar aos 12.', 'mark' => 'score'],
            ],
        ];
    }

    // ------------------------------------------------------------------
    // 4. Correr do truco
    // ------------------------------------------------------------------

    private static function correr(): array
    {
        return [
            'title' => 'Responder: correr',
            'summary' => 'Quando o truco vem do outro lado e as cartas são fracas.',
            'icon' => '🏃',
            'vira' => 'Ao',
            'hands' => [
                0 => ['4e', '5o', '6c'],
                1 => ['2p', '3c', 'Kc'],
                2 => ['7e', 'Qc', 'Je'],
                3 => ['3e', 'Ap', '2o'],
            ],
            'steps' => [
                ['say' => 'Vira Ás, manilhas são os 2. Olha para as tuas cartas: 4, 5 e 6. É das piores mãos possíveis.', 'mark' => 'hand'],
                ['you' => 'play', 'card' => '6c', 'say' => 'Joga o 6 de copas.'],
                ['bot' => 1, 'do' => 'truco', 'say' => 'A Rita pediu TRUCO! Quando te pedem truco tens 3 escolhas: aceitar (a mão passa a valer 3), correr (desistes da mão) ou aumentar para seis.', 'mark' => 'truco'],
                ['say' => 'Qualquer jogador da equipa pode responder. Com estas cartas, aceitar seria arriscar perder 3 pontos.'],
                ['you' => 'run', 'say' => 'Carrega em Correr.'],
                ['say' => 'Correste: eles ganham só o que a mão valia antes do pedido, 1 ponto. Saber correr na hora certa poupa muitos pontos.', 'mark' => 'score'],
                ['say' => 'Dica: os outros também blefam! Às vezes pedem truco com cartas fracas para te assustar. Com o tempo vais aprender a desconfiar.'],
            ],
        ];
    }

    // ------------------------------------------------------------------
    // 5. Aumentar: seis, nove e doze
    // ------------------------------------------------------------------

    private static function seis(): array
    {
        return [
            'title' => 'Seis, nove e doze',
            'summary' => 'Responder a um truco com um aumento.',
            'icon' => '🔥',
            'vira' => 'Jo',
            'hands' => [
                0 => ['Kp', 'Kc', '4o'],
                1 => ['3o', '2e', '5c'],
                2 => ['Ae', '6e', '7o'],
                3 => ['3e', 'Qp', 'Ko'],
            ],
            'steps' => [
                ['say' => 'Vira valete, manilhas são os reis. Tens o rei de paus (o zap!) e o rei de copas. Uma mão fortíssima.', 'mark' => 'hand'],
                ['you' => 'play', 'card' => 'Kc', 'say' => 'Joga o rei de copas.'],
                ['bot' => 1, 'do' => 'truco', 'say' => 'A Rita pediu TRUCO. Com o zap na mão, não vamos só aceitar...', 'mark' => 'truco'],
                ['say' => 'Podes responder com um aumento: SEIS. É o mesmo que aceitar o truco e pedir logo mais. Depois do seis vem o nove e por fim o doze.', 'mark' => 'value'],
                ['you' => 'raise', 'say' => 'Carrega em SEIS!', 'mark' => 'truco'],
                ['bot' => 3, 'do' => 'accept', 'say' => 'O Tó aceitou. A mão vale agora 6 pontos. Se tivessem corrido, ganhávamos 3 (o valor do truco que já tinham pedido).', 'mark' => 'value'],
                ['bot' => 1, 'do' => 'play', 'card' => '3o'],
                ['bot' => 2, 'do' => 'play', 'card' => '6e'],
                ['bot' => 3, 'do' => 'play', 'card' => 'Ko', 'say' => 'O Tó jogou o rei de ouros, a manilha mais fraca. O teu rei de copas ganha.'],
                ['say' => 'Primeira vaza nossa. Repara: só a equipa que não fez o último pedido pode aumentar de novo. Agora quem podia pedir nove eram eles.', 'mark' => 'rounds'],
                ['you' => 'play', 'card' => 'Kp', 'say' => 'Remata com o zap, o rei de paus.'],
                ['bot' => 1, 'do' => 'play', 'card' => '2e'],
                ['bot' => 2, 'do' => 'play', 'card' => '7o'],
                ['bot' => 3, 'do' => 'play', 'card' => '3e'],
                ['say' => 'Duas vazas, mão ganha: 6 pontos de uma vez!', 'mark' => 'score'],
            ],
        ];
    }

    // ------------------------------------------------------------------
    // 6. Mão de onze
    // ------------------------------------------------------------------

    private static function maoDeOnze(): array
    {
        return [
            'title' => 'Mão de onze',
            'summary' => 'Com 11 pontos, vês as cartas do parceiro e decides se jogas.',
            'icon' => '🧊',
            'score' => [11, 8],
            'vira' => '6o',
            'hands' => [
                0 => ['7c', '3e', '5o'],
                1 => ['7o', '3o', 'Kc'],
                2 => ['7p', '2c', '4e'],
                3 => ['Ae', 'Je', '2e'],
            ],
            'steps' => [
                ['say' => 'Estamos a ganhar 11 a 8. Falta 1 ponto! Quando uma equipa chega aos 11, joga-se a mão de onze.', 'mark' => 'score'],
                ['say' => 'Na mão de onze, a tua equipa vê as cartas do parceiro antes de decidir. O Zé tem o 7 de paus: com a vira 6, os 7 são manilhas e esse é o zap!', 'mark' => 'partner'],
                ['say' => 'Se jogarem, a mão vale 3 pontos. Se correrem, os adversários ganham 1 ponto. Nesta mão ninguém pode pedir truco.', 'mark' => 'value'],
                ['you' => 'eleven_play', 'say' => 'Tens a manilha de copas e o parceiro tem o zap. Carrega em Jogar.'],
                ['you' => 'play', 'card' => '7c', 'say' => 'Joga o 7 de copas.'],
                ['bot' => 1, 'do' => 'play', 'card' => '7o', 'say' => 'A Rita jogou o 7 de ouros, também manilha, mas ouros é o naipe mais fraco.'],
                ['bot' => 2, 'do' => 'play', 'card' => '4e'],
                ['bot' => 3, 'do' => 'play', 'card' => '2e'],
                ['you' => 'play', 'card' => '3e', 'say' => 'Vaza nossa. Joga agora o 3 de espadas.'],
                ['bot' => 1, 'do' => 'play', 'card' => '3o'],
                ['bot' => 2, 'do' => 'play', 'card' => '7p', 'say' => 'O Zé fecha com o zap!'],
                ['bot' => 3, 'do' => 'play', 'card' => 'Ae'],
                ['say' => 'Ganhámos a partida! Uma última regra: se as duas equipas chegarem aos 11, é a mão de ferro. Vale 1 ponto, ninguém vê cartas e não há truco.', 'mark' => 'score'],
                ['say' => 'Já sabes o essencial do truco paulista. Agora é praticar contra os bots fáceis!'],
            ],
        ];
    }
}
