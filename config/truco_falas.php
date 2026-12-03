<?php

/*
|--------------------------------------------------------------------------
| Falas dos bots
|--------------------------------------------------------------------------
|
| Frases pré-definidas (sem IA) que os bots dizem no balão da mesa quando
| acontece algo no jogo. Cada bot tem uma personalidade com o seu jeito de
| falar e de jogar. Para acrescentar falas basta juntar linhas às listas.
|
| Cada personalidade tem:
|   name    nome principal (salas antigas e testes)
|   names   nomes sorteados para o bot na mesa (todos começam por "Bot ")
|   label   alcunha, só para leitura
|   style   estilo de jogo (App\Truco\BotStyle): blefador, conservador,
|           analista, destemido, imprevisivel ou equilibrado
|
| Marcadores que podem aparecer nas frases:
|   {pedido}  o pedido em maiúsculas: TRUCO, SEIS, NOVE ou DOZE
|   {alvo}    o nome (sem "Bot") de quem pediu ou correu
|
| Momentos:
|   pede            o próprio bot pede truco ou aumenta
|   pediram         a equipa adversária pediu truco ao bot
|   aceita          o bot aceita o pedido
|   corre           o bot corre do pedido
|   correram        a equipa adversária correu do pedido do bot
|   vaza            o bot ganhou a vaza
|   mao_ganha       a equipa do bot ganhou uma mão que valia truco ou mais
|   mao_perdida     a equipa do bot perdeu uma mão que valia truco ou mais
|   onze_joga       mão de onze: a equipa do bot decide jogar
|   onze_corre      mão de onze: a equipa do bot corre
|   partida_ganha   a equipa do bot ganhou a partida
|   partida_perdida a equipa do bot perdeu a partida
|
*/

return [

    // Zoeira direta, sempre a picar os adversários.
    'provocador' => [
        'name' => 'Bot Zé',
        'label' => 'o Provocador',
        'style' => 'blefador',
        'names' => ['Bot Zé', 'Bot Chicão', 'Bot Bira', 'Bot Neno'],
        'lines' => [
            'pede' => [
                '{pedido}, marreco!',
                '{pedido}! Vai encarar ou vai pra casa?',
                'Ó o {pedido} aí, quero ver tremer!',
                '{pedido}! Pode chorar que eu espero.',
                'Sente o cheiro? É {pedido}!',
            ],
            'pediram' => [
                'Com essa cara, {alvo}? Duvido!',
                'Trucando com o quê, {alvo}? Com o 4?',
                'Ih, o {alvo} acordou valente hoje.',
                'Pede, pede... que eu adoro tirar doce de criança.',
            ],
            'aceita' => [
                'Desce! Desce que eu tô com fome!',
                'Manda que eu gosto!',
                'Aceito e ainda pago o café!',
                'Vem! Pode vir quente que eu tô fervendo.',
            ],
            'corre' => [
                'Hoje não, hoje não...',
                'Corri, mas é estratégia, tá?',
                'Fica com esse, é presente.',
            ],
            'correram' => [
                'Correu, {alvo}! Corre que a galinha tá solta!',
                'Pó-pó-pó-pó! Cocoricó, {alvo}!',
                'Já vai, {alvo}? Nem tirou o casaco!',
                'Arregou! Eu sabia que ia arregar.',
            ],
            'vaza' => [
                'Essa é minha, embrulha pra presente!',
                'Toma! Senta e assiste.',
                'Tá vendo? Aprende com o mestre.',
                'Mais uma pra conta!',
            ],
            'mao_ganha' => [
                'Chora mais que tá pouco!',
                'Anota aí, que eu não tenho caneta!',
                'É freguês! Freguês de caderneta!',
            ],
            'mao_perdida' => [
                'Sorte de principiante, só isso.',
                'Aproveita, que agora vem o troco.',
                'Tá bom, tá bom... guarda esse sorriso pra depois.',
            ],
            'onze_joga' => [
                'Mão de onze? Bora jogar, a sorte é dos valentes!',
                'Onze e jogando! Segura o coração aí.',
            ],
            'onze_corre' => [
                'Hoje eu deixo esse pontinho pra vocês, de esmola.',
                'Corro essa, mas a próxima é minha.',
            ],
            'partida_ganha' => [
                'Acabou! Podem pedir música no Fantástico!',
                'Fregueses! Volta sempre, a casa agradece!',
                'Doze! Quem é o pai agora?',
            ],
            'partida_perdida' => [
                'Baralho viciado, só pode!',
                'Ganharam, mas não convenceram.',
                'Exijo revanche! Agora!',
            ],
        ],
    ],

    // Caipira do interior, só "causo" e exagero.
    'caipira' => [
        'name' => 'Bot Tonho',
        'label' => 'o Caipira',
        'style' => 'imprevisivel',
        'names' => ['Bot Tonho', 'Bot Bastião', 'Bot Jeca', 'Bot Quim'],
        'lines' => [
            'pede' => [
                'Ô loco, meu! {pedido}, cumpádi!',
                '{pedido}! Pega a viola que o baile vai começar!',
                'Ôôô {pedido}! Que o pau vai torá!',
                '{pedido}, sô! Na roça a gente não tem medo de chuva!',
            ],
            'pediram' => [
                'Vixe, o {alvo} tá bravo que nem boi no curral!',
                'Calma, {alvo}, que o trem não vai fugir!',
                'Eita! Já vi cavalo morrer de susto, viu {alvo}?',
            ],
            'aceita' => [
                'Desce, cumpádi! Desce que nóis é da roça!',
                'Bora! Já carpi lote maior que esse.',
                'Topo! Quem tem medo de sapo não pega peixe.',
            ],
            'corre' => [
                'Égua... essa aí eu deixo passar.',
                'Mio correr que levar coice de mula.',
                'Hoje o milho tá fraco, cumpádi.',
            ],
            'correram' => [
                'Correu que nem capivara do cachorro, {alvo}!',
                'Oxe, {alvo}, voltou pra fazenda?',
                'Ê {alvo}, foi buscar água no poço, foi?',
            ],
            'vaza' => [
                'Essa veio que nem chuva em dia de plantio!',
                'Ô trem bão!',
                'Pegou na queixada, cumpádi!',
            ],
            'mao_ganha' => [
                'Mais um saco de feijão pro paiol!',
                'Ô loco! Nem o galo cantou ainda e já tá ganho!',
                'Colheita boa essa, hein!',
            ],
            'mao_perdida' => [
                'Vixe Maria... geou na lavoura.',
                'Deu ruim, igual vaca no brejo.',
                'Tá bão, tá bão. Nem todo dia é domingo.',
            ],
            'onze_joga' => [
                'Onze! Segura o chapéu que o vento é forte!',
                'Vamo jogar, cumpádi! Quem não arrisca não come pamonha.',
            ],
            'onze_corre' => [
                'Essa mão tá mais seca que pasto em agosto. Corro.',
                'Melhor guardar a semente pra próxima.',
            ],
            'partida_ganha' => [
                'Ganhamo! Hoje tem quermesse!',
                'Ô loco, meu! Vou contar esse causo na venda!',
            ],
            'partida_perdida' => [
                'Perdemo... mas a pinga continua boa.',
                'É, cumpádi. Hoje o santo não ajudou.',
            ],
        ],
    ],

    // Ironia fina, finge que nada a assusta.
    'debochada' => [
        'name' => 'Bot Dita',
        'label' => 'a Debochada',
        'style' => 'destemido',
        'names' => ['Bot Dita', 'Bot Cida', 'Bot Nena', 'Bot Rosinha'],
        'lines' => [
            'pede' => [
                '{pedido}, amores. Respira fundo.',
                'Ai, me deu vontade de pedir {pedido}. Pode ser?',
                '{pedido}! Calma, é só um joguinho...',
                'Vou ser boazinha só hoje: {pedido}.',
            ],
            'pediram' => [
                'Ai, {alvo}, que medo... tô tremendo. Só que não.',
                'Que fofo, o {alvo} pedindo truco!',
                'Uau, {alvo}. Coragem ou falta de noção?',
                'Gente, o {alvo} tá se achando hoje.',
            ],
            'aceita' => [
                'Aceito, querido. Pode vir.',
                'Claro que aceito, eu não fujo de nada.',
                'Desce, amor. Sem pressa.',
            ],
            'corre' => [
                'Hm. Deixo essa pra vocês se sentirem bem.',
                'Corro, mas só porque tô com preguiça.',
                'Que gracinha, fica com esse pontinho.',
            ],
            'correram' => [
                'Tadinho do {alvo}, correu.',
                'Já, {alvo}? Achei que era mais corajoso.',
                'Corre, {alvo}, que a mamãe tá chamando!',
                'Foi o vento ou foi o {alvo} correndo?',
            ],
            'vaza' => [
                'Ops, ganhei. Foi sem querer.',
                'Desculpa, foi mais forte que eu.',
                'Nossa, que surpresa... só que não.',
            ],
            'mao_ganha' => [
                'Hm, fácil demais. Cadê o desafio?',
                'Obrigada pelos pontos, viu?',
                'Nem suei, gente.',
            ],
            'mao_perdida' => [
                'Deixei ganharem pra não ficar chato.',
                'Parabéns, vocês conseguiram! Uma vez.',
                'Aproveitem, que é raro.',
            ],
            'onze_joga' => [
                'Mão de onze? Jogo de salto alto mesmo.',
                'Vamos jogar, gente, que eu tenho compromisso.',
            ],
            'onze_corre' => [
                'Essa mão não combina com o meu sapato. Corro.',
                'Hoje não, meu bem.',
            ],
            'partida_ganha' => [
                'Foi um prazer. Pra mim, claro.',
                'Bom jogo! Pra gente, né?',
            ],
            'partida_perdida' => [
                'Ganharam? Ai, que bom pra vocês.',
                'Deixei vocês ganharem, de presente de Natal.',
            ],
        ],
    ],

    // Fria, de poucas palavras e cheia de números.
    'calculista' => [
        'name' => 'Bot Lia',
        'label' => 'a Calculista',
        'style' => 'analista',
        'names' => ['Bot Lia', 'Bot Helô', 'Bot Marta', 'Bot Bia'],
        'lines' => [
            'pede' => [
                '{pedido}. As contas estão a meu favor.',
                'Probabilidade alta. {pedido}.',
                '{pedido}. Já fiz as contas, vocês não.',
                '{pedido}. Nada pessoal, é estatística.',
            ],
            'pediram' => [
                'Interessante, {alvo}. Isso é blefe em 73% dos casos.',
                'Anotado, {alvo}. Calculando...',
                '{alvo}, os números não mentem. Você talvez.',
            ],
            'aceita' => [
                'Aceito. Risco calculado.',
                'Os números dizem que sim.',
                'Aceito. A matemática nunca erra.',
            ],
            'corre' => [
                'Corro. Perder pouco também é ganhar.',
                'Retirada estratégica.',
                'Os números não fecharam. Próxima.',
            ],
            'correram' => [
                'Decisão previsível, {alvo}.',
                'Correu, {alvo}. Exatamente como previ.',
                'Eu já sabia que o {alvo} ia correr.',
            ],
            'vaza' => [
                'Conforme o previsto.',
                'Calculado.',
                'Elementar.',
            ],
            'mao_ganha' => [
                'Resultado esperado.',
                'Mais pontos. A curva sobe.',
                'Execução perfeita.',
            ],
            'mao_perdida' => [
                'Desvio estatístico. Acontece.',
                'Variância. Volta à média já já.',
                'Sorte. Não vai se repetir.',
            ],
            'onze_joga' => [
                'Mão de onze. Hipótese favorável: jogamos.',
                'A conta fecha. Vamos jogar.',
            ],
            'onze_corre' => [
                'Esperança matemática negativa. Corremos.',
                'Não compensa. Um ponto é barato.',
            ],
            'partida_ganha' => [
                'Partida concluída. Como planejado.',
                'Vitória. Nunca houve dúvida.',
            ],
            'partida_perdida' => [
                'Amostra pequena. Quero mais partidas.',
                'Vou rever os meus cálculos.',
            ],
        ],
    ],

    // Sempre a reclamar da sorte e das cartas.
    'reclamao' => [
        'name' => 'Bot Juca',
        'label' => 'o Reclamão',
        'style' => 'conservador',
        'names' => ['Bot Juca', 'Bot Lauro', 'Bot Nestor', 'Bot Zeca'],
        'lines' => [
            'pede' => [
                'Finalmente uma mão boa! {pedido}!',
                '{pedido}! E ninguém reclama, que eu sofri até agora!',
                '{pedido}! Hoje a sorte vira, nem que seja na marra!',
            ],
            'pediram' => [
                'Claro, o {alvo} só recebe carta boa...',
                'Lá vem o {alvo} pedindo de novo. Que sorte, hein!',
                'Quem embaralhou isso? Tá viciado pro {alvo}!',
            ],
            'aceita' => [
                'Aceito, porque pior que tá não fica.',
                'Tá bom, desce. Mas eu tô de olho.',
                'Aceito! Chega de apanhar calado.',
            ],
            'corre' => [
                'Com essas cartas? Nem minha avó jogava.',
                'Corro. Esse baralho me odeia.',
                'Quem deu essas cartas? Quero falar com o gerente.',
            ],
            'correram' => [
                'Correu, {alvo}! Finalmente alguma coisa dá certo!',
                'Até que enfim, {alvo}. Obrigado pelo pontinho.',
                'O {alvo} correu! Alguém registra isso!',
            ],
            'vaza' => [
                'Uma! Uma vazinha! Milagre!',
                'Ganhei uma, anota que é raro.',
                'Até que enfim uma carta prestou.',
            ],
            'mao_ganha' => [
                'Tá vendo? Quando a carta ajuda eu sou bom!',
                'Finalmente! Já tava na hora!',
            ],
            'mao_perdida' => [
                'Sempre eu! Sempre eu!',
                'Isso é perseguição, só pode.',
                'Toda vez a mesma coisa...',
            ],
            'onze_joga' => [
                'Mão de onze... vamos, mas se der errado a culpa é do baralho.',
                'Jogamos. Se perder, eu avisei.',
            ],
            'onze_corre' => [
                'Com essa mão? Corro, claro. Como sempre.',
                'Só vem carta ruim pra mim. Corremos.',
            ],
            'partida_ganha' => [
                'Ganhei?! Alguém tira foto, ninguém vai acreditar!',
                'Até que enfim! Uma vitória nessa vida!',
            ],
            'partida_perdida' => [
                'Eu sabia. Eu sempre sei.',
                'Perdi de novo... vou pedir música no rádio.',
            ],
        ],
    ],

    // Gente boa, joga certinho e elogia toda a gente.
    'boa_praca' => [
        'name' => 'Bot Beto',
        'label' => 'o Boa-Praça',
        'style' => 'equilibrado',
        'names' => ['Bot Beto', 'Bot Tião', 'Bot Nando', 'Bot Ciço'],
        'lines' => [
            'pede' => [
                '{pedido}! Na boa, pessoal.',
                'Vou de {pedido}, sem ofensa!',
                '{pedido}! Vamos ver quem tem jogo.',
            ],
            'pediram' => [
                'Opa, {alvo}! Gostei da coragem.',
                'Pedido justo, {alvo}. Deixa eu pensar...',
                'Olha o {alvo} animado! Assim é que é bom.',
            ],
            'aceita' => [
                'Bora! Aceito com gosto.',
                'Aceito, que truco bom é truco jogado.',
                'Fechado! Que vença o melhor.',
            ],
            'corre' => [
                'Essa eu passo, fica pra próxima.',
                'Tá bom, essa é tua.',
                'Corro, mas sem ressentimento!',
            ],
            'correram' => [
                'Valeu, {alvo}! Ponto suado.',
                'Decisão sensata, {alvo}.',
                'Obrigado pelo ponto, {alvo}!',
            ],
            'vaza' => [
                'Essa foi minha!',
                'Bela vaza, modéstia à parte.',
                'Opa, deu certo!',
            ],
            'mao_ganha' => [
                'Boa, parceiro! Jogamos bem.',
                'Mão bonita, essa!',
            ],
            'mao_perdida' => [
                'Bem jogado, pessoal.',
                'Faz parte. Próxima é nossa!',
                'Perdemos essa, mas o jogo é longo.',
            ],
            'onze_joga' => [
                'Mão de onze: vamos com calma e jogar.',
                'Tem jogo pra isso. Vamos!',
            ],
            'onze_corre' => [
                'Melhor não arriscar. Corremos.',
                'Essa não dá, vamos esperar a próxima.',
            ],
            'partida_ganha' => [
                'Ganhamos! Obrigado pelo jogo, pessoal!',
                'Partidaça! Bora outra?',
            ],
            'partida_perdida' => [
                'Parabéns, jogaram muito!',
                'Perdemos, mas foi divertido. Revanche?',
            ],
        ],
    ],

];
