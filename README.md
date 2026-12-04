# Truco Paulista

Truco paulista no navegador, em tempo real, para 4 jogadores (2 contra 2). Joga com amigos numa sala privada por link; os lugares vazios ficam com bots.

## Stack

| Camada | Escolha |
|---|---|
| Backend e regras | Laravel 13 (PHP 8.3) |
| Tempo real | Laravel Reverb (WebSockets) |
| Interface | Vue 3 + Inertia + Tailwind 4 |
| Mesas ativas | Cache do Laravel (Redis em produção) |
| Histórico de partidas | Base de dados (`truco_matches`) |
| Bots | Jobs em fila (`BotTurn`) |

## Como correr localmente

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
npm install && npm run build

# arranca o site, o Reverb e a fila dos bots num só terminal
composer run dev
```

Abre http://localhost:8000, cria uma sala e partilha o link.

## Testes

```bash
php artisan test
```

Para comparar os níveis dos bots, põe-nos a jogar entre si:

```bash
php artisan truco:simular --partidas=400
```

Os testes cobrem as regras (vazas, empates, truco/seis/nove/doze, correr, mão de onze, mão de ferro, fim aos 12 pontos), 30 partidas completas só com bots e o fluxo das salas por HTTP.

## Como está organizado

- `app/Truco/Card.php`: baralho de 40 cartas, vira, manilha e força das cartas.
- `app/Truco/TrucoGame.php`: motor de regras. O servidor decide tudo; o estado é um array simples, fácil de guardar no Redis.
- `app/Truco/Bot.php`: bots fácil, médio e difícil. Decidem só a partir de `BotView.php`, que tem apenas o que um jogador naquele lugar veria.
- `app/Truco/HandSimulator.php`: o bot difícil imagina várias distribuições possíveis das cartas que não vê e calcula a hipótese de ganhar a mão.
- `app/Truco/RoomService.php`: salas, lugares, bloqueio contra jogadas simultâneas, vista de cada jogador e agendamento dos bots.
- `app/Events/RoomUpdated.php`: aviso em tempo real. Leva só a versão da mesa; cada jogador vai buscar a sua vista por HTTP, por isso as cartas nunca passam num canal público.
- `app/Truco/ChatService.php` e `app/Events/ChatMessageSent.php`: conversa da mesa (mensagens e reações). Guarda as últimas 30 por sala, à parte da mesa, e limita a 5 mensagens por 10 s por jogador.
- `resources/js/pages/Room.vue`: sala de espera e mesa (animações das cartas, aviso de vez, grito de truco).
- `app/Ranking/RankingService.php`: guarda cada partida terminada (`truco_matches` + `match_players`) e atualiza o ranking das contas.
- `app/Http/Controllers/AuthController.php` e `RankingController.php`: criar conta, entrar/sair, tabela do ranking e perfil de cada jogador.
- `resources/js/components/TableChat.vue`: painel da conversa, com frases rápidas.
- `resources/js/composables/useSounds.js`: sons gerados no navegador, com botão para silenciar.

## Regras implementadas

- Baralho sem 8, 9 e 10. Ordem: 4 5 6 7 Q J K A 2 3.
- Manilha é a carta seguinte à vira. Naipes das manilhas: ouros < espadas < copas < paus (zap).
- Mão à melhor de 3 vazas. Empates: empate na 1.ª decide a 2.ª; empate na 2.ª ou 3.ª dá a mão a quem fez a 1.ª; três empates, ninguém pontua.
- Truco (3), seis (6), nove (9), doze (12). Só se pede na própria vez; a mesma equipa não aumenta duas vezes seguidas; quem corre dá à outra equipa o valor anterior.
- Mão de onze: a equipa com 11 vê as cartas do parceiro e decide jogar (vale 3) ou correr (adversário ganha 1). Sem truco.
- Mão de ferro (11 a 11): vale 1 e sem truco.
- Partida até 12 pontos.

## Contas e ranking

- Jogar como convidado continua possível. Com conta, o nome à mesa é o da conta e o lugar acompanha a conta em qualquer browser.
- Ranking ELO por equipa. Todos começam com 1000 pontos (mínimo 100).
- Força de cada lugar: conta = os seus pontos; convidado = 1000; bot fácil 800, médio 1000, difícil 1200. A equipa vale a média dos dois lugares.
- Peso cheio (K = 32) quando a equipa adversária tem pelo menos uma conta; meio peso (K = 16) contra só bots e convidados.
- Só conta para o ranking quem estava sentado quando a partida começou. Quem entra a meio fica com a partida no histórico, sem pontos. Quem sai a meio continua responsável pelo resultado.
- Perfil (`/jogadores/{id}`): pontos, máximo, posição, vitórias/derrotas, trucos pedidos e as últimas 20 partidas.

## Publicar online

Imagem Docker (`Dockerfile`) e `docker-compose.prod.yml` com site, fila, Reverb, MySQL e Redis, prontos para o Coolify. Passo a passo em [docs/DEPLOY.md](docs/DEPLOY.md).

## Próximos passos sugeridos

- Publicar na VPS seguindo o guia de deploy.
- Torneios ou partidas rápidas com emparelhamento automático.
- Bot que conversa com IA (opcional, com custo por mensagem).
