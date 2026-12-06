# Publicar o Truco Paulista

Há dois caminhos, com a mesma imagem (`Dockerfile`):

| Painel | Ficheiro | MySQL e Redis |
|---|---|---|
| **Dokploy** (o que está na VPS) | `docker-compose.dokploy.yml` | Partilhados, no projeto "Infra" do Dokploy |
| Coolify | `docker-compose.prod.yml` | Próprios, dentro do mesmo compose |

# Dokploy (Hostinger KVM 1)

O truco corre como um serviço **Compose** do Dokploy com 4 contentores. O MySQL e o Redis vêm do projeto **Infra**, partilhados com outros projetos (cada um com a sua base de dados).

| Serviço | Para quê | Porta interna | Memória máx. |
|---|---|---|---|
| `truco-app` | Site (Nginx + PHP 8.3). No arranque corre as migrações e as caches | 8080 | 512 MB |
| `truco-queue` | Jogadas dos bots e emails | — | 192 MB |
| `truco-scheduler` | Junta as pessoas da fila automática ("Jogar agora") a cada 2 s | — | 192 MB |
| `truco-reverb` | Tempo real (WebSockets) | 8000 | 256 MB |

Em uso normal o conjunto gasta cerca de 300 a 400 MB; os limites só evitam que um serviço descontrolado tire memória aos outros projetos. O site usa no máximo 6 processos PHP (a imagem traz 20 por padrão).

Os nomes têm o prefixo `truco-` porque todos os projetos ligados à `dokploy-network` partilham os nomes dos serviços: um `app` genérico podia apontar para outro projeto.

## D1. Redis no projeto Infra

Se ainda não existir: **Infra → Create Service → Database → Redis**, versão 7, com palavra-passe. Depois de criado, anota o **App Name** interno (no nosso caso `infra-redis-orgo1g`): é o `REDIS_HOST`. Não precisa de porta externa.

O MySQL já existe: host `infra-mysql-fx1uar`, porta 3306, base de dados e utilizador `truco`.

## D2. Criar o serviço Compose

1. Cria um projeto **Truco** e lá dentro **Create Service → Compose**.
   - Name: `truco`
   - Compose Type: **Docker Compose** (não "Stack": o Stack não constrói imagens)
2. Separador **General → Provider**:
   - **GitHub** (recomendado: deploy automático sem configurar webhook). Se ainda não ligaste o GitHub, faz antes **Settings → Git → GitHub → Create GitHub App** e dá acesso ao repositório `truco-paulista`.
   - Repository `truco-paulista`, Branch `main`
   - Compose Path: `./docker-compose.dokploy.yml`
   - Carrega em **Save**.
3. Em **Advanced**, deixa **Isolated Deployment** desligado: o compose já liga tudo à `dokploy-network`, onde estão o MySQL, o Redis e o Traefik.

## D3. Variáveis de ambiente

No separador **Environment**, cola isto e troca os valores `GERAR`:

```env
APP_KEY=base64:GERAR
APP_URL=https://truco.gstang.tech

# Endereço público do Reverb (sem https://). Entra no JavaScript na compilação.
REVERB_PUBLIC_HOST=truco-ws.gstang.tech
REVERB_APP_ID=truco
REVERB_APP_KEY=GERAR
REVERB_APP_SECRET=GERAR

# MySQL partilhado (projeto Infra)
DB_HOST=infra-mysql-fx1uar
DB_PORT=3306
DB_DATABASE=truco
DB_USERNAME=truco
DB_PASSWORD=GERAR

# Redis partilhado (projeto Infra)
REDIS_HOST=infra-redis-orgo1g
REDIS_PORT=6379
REDIS_PASSWORD=GERAR

# Email: "log" não envia nada (o jogo funciona na mesma). Para enviar, ver "Email" mais abaixo.
MAIL_MAILER=log
MAIL_FROM_ADDRESS=nao-responder@gstang.tech

# Notificações push (opcional). Sem estas duas linhas ficam desligadas.
VAPID_PUBLIC_KEY=GERAR
VAPID_PRIVATE_KEY=GERAR
```

| Variável | Como obter |
|---|---|
| `APP_KEY` | No teu PC, na pasta do projeto: `php artisan key:generate --show` |
| `REVERB_APP_KEY`, `REVERB_APP_SECRET` | Dois valores diferentes de `openssl rand -hex 16` (ou qualquer gerador de texto aleatório, 32 letras/números) |
| `DB_PASSWORD` | A palavra-passe do utilizador `truco` do MySQL do Infra |
| `REDIS_PASSWORD` | Palavra-passe do Redis do Infra (o utilizador é `default`, não é preciso indicá-lo) |
| `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY` | No teu PC, na pasta do projeto: `php artisan truco:push-chaves` (gera-se uma vez; se mudarem, quem já tinha notificações ligadas tem de as ligar outra vez) |

Carrega em **Save**. O Dokploy grava estas variáveis num `.env` ao lado do compose, e o compose passa-as aos contentores. `REVERB_APP_KEY` e `REVERB_PUBLIC_HOST` também entram na compilação do JavaScript: se mudarem, é preciso novo deploy.

## D4. Domínios

O DNS já está pronto (registo wildcard `*.gstang.tech` para o IP da VPS). O Reverb usa `truco-ws.gstang.tech` e não `ws.truco.gstang.tech` porque o wildcard só cobre um nível: `ws.truco` precisaria de mais um registo DNS. No separador **Domains**, adiciona dois:

| Service Name | Host | Path | Container Port | HTTPS | Certificate |
|---|---|---|---|---|---|
| `truco-app` | `truco.gstang.tech` | `/` | `8080` | ligado | Let's Encrypt |
| `truco-reverb` | `truco-ws.gstang.tech` | `/` | `8000` | ligado | Let's Encrypt |

O Dokploy acrescenta sozinho as labels do Traefik no deploy (podes vê-las em **Preview Compose**). O browser usa sempre a porta 443.

## D5. Deploy

1. Carrega em **Deploy** e acompanha em **Deployments**. O primeiro demora vários minutos com 1 CPU (a compilação do frontend é a parte mais pesada).
2. Quando os 4 contentores estiverem a correr, abre `https://truco.gstang.tech`.
3. Faz o teste rápido da secção [4. Deploy](#4-deploy) (bots, Reverb, "Jogar agora").

### Deploy automático

- Com o provider **GitHub**, cada push na `main` faz deploy sozinho (confirma que **Autodeploy** está ligado em **General**).
- Com o provider **Git** (URL pública), copia o **Webhook URL** do separador **Deployments** e adiciona-o no GitHub em **Settings → Webhooks** do repositório (Content type `application/json`, evento "Just the push event").

### Ligar e desligar o projeto

Para libertar memória para outro projeto, usa **Stop** no serviço `truco`; **Start** (ou **Deploy**) volta a ligá-lo. Contas, ranking e histórico ficam no MySQL e as mesas a decorrer no Redis, ambos no Infra, que fica sempre ligado; ao voltar a ligar, está tudo como estava.

### Problemas comuns no Dokploy

| Sintoma | Causa provável |
|---|---|
| `truco-app` reinicia sem parar, log com "Connection refused" ou "getaddrinfo" | `DB_HOST` ou `REDIS_HOST` errado: tem de ser o App Name interno do serviço no Infra |
| "network dokploy-network not found" | O compose está como "Stack" em vez de "Docker Compose" |
| Erro 404 do Traefik no domínio | Domínio associado ao serviço errado ou porta errada (8080 no site, 8000 no Reverb) |
| Certificado inválido nos primeiros minutos | O Let's Encrypt ainda está a emitir; espera 1 a 2 minutos |

# Coolify

Guia curto para pôr o jogo online numa VPS da Hostinger com o Coolify. Tudo corre em contentores a partir de `docker-compose.prod.yml`.

## O que fica a correr

| Serviço | Para quê | Porta interna |
|---|---|---|
| `app` | Site (Nginx + PHP 8.3). No arranque corre as migrações e as caches | 8080 |
| `queue` | Jogadas dos bots e emails | — |
| `scheduler` | Tarefas agendadas: junta as pessoas da fila automática ("Jogar agora") a cada 2 s | — |
| `reverb` | Tempo real (WebSockets) | 8000 |
| `mysql` | Contas, ranking e histórico | — |
| `redis` | Mesas ativas, cache, sessões e fila | — |

O site e o Reverb precisam de **dois endereços com HTTPS**, por exemplo:

- `truco.exemplo.com` → site
- `ws.truco.exemplo.com` → Reverb

## 1. Preparar a VPS e o domínio

1. Na Hostinger, cria a VPS **KVM 1** com o modelo **Ubuntu + Coolify** (já vem instalado).
2. Abre o Coolify em `http://IP-DA-VPS:8000`, cria a conta de administrador e confirma que o servidor `localhost` está "Reachable".
3. No teu fornecedor de domínio, cria dois registos **A** a apontar para o IP da VPS: `truco` e `ws.truco` (ou os nomes que quiseres).

> Com só 1 CPU, cada deploy demora alguns minutos (a compilação do frontend é a parte mais pesada). É normal.

## 2. Criar o recurso no Coolify

1. **Projects → New → Add Resource → Public Repository** (o repositório é público).
   - URL: `https://github.com/GabrielStangarlin/truco-paulista`
   - Branch: `main`
   - Build Pack: **Docker Compose**
   - Docker Compose Location: `/docker-compose.prod.yml`
2. Depois de carregar o ficheiro, o Coolify mostra os serviços. Em **Domains**:
   - `app`: `https://truco.exemplo.com:8080`
   - `reverb`: `https://ws.truco.exemplo.com:8000`

   O `:8080` e o `:8000` dizem ao Coolify para que porta do contentor encaminhar; o browser usa sempre a 443. O certificado HTTPS é criado sozinho.

## 3. Variáveis de ambiente

Copia o conteúdo de [`.env.production.example`](../.env.production.example) para **Environment Variables** e preenche:

| Variável | Como obter |
|---|---|
| `APP_KEY` | No teu PC: `php artisan key:generate --show` |
| `APP_URL` | `https://truco.exemplo.com` |
| `REVERB_PUBLIC_HOST` | `ws.truco.exemplo.com` (sem `https://`) |
| `REVERB_APP_KEY`, `REVERB_APP_SECRET` | `openssl rand -hex 16` (um para cada) |
| `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `REDIS_PASSWORD` | `openssl rand -hex 16` (um para cada) |
| `MAIL_*` | Conta SMTP para o email de recuperar palavra-passe |

**Importante:** marca `REVERB_APP_KEY` e `REVERB_PUBLIC_HOST` como **Build Variable**. Entram no JavaScript na compilação; se mudarem, é preciso novo deploy.

### Email

O jogo só envia um email: o de recuperar a palavra-passe. Qualquer SMTP serve:

- **Email da Hostinger** (se o domínio tiver caixa de correio): `smtp.hostinger.com`, porta `465`, `MAIL_SCHEME=smtps`.
- **Brevo, Resend ou Mailgun**: têm plano gratuito; usa os dados SMTP que eles dão.

Sem email configurado, o jogo funciona na mesma; só a recuperação de palavra-passe fica sem enviar.

## 4. Deploy

1. Carrega em **Deploy** e acompanha o registo. O primeiro demora mais (descarrega imagens e compila tudo).
2. Quando os 6 serviços estiverem verdes, abre `https://truco.exemplo.com`.
3. Teste rápido:
   - Cria uma sala e começa contra bots: se os bots jogam, a **fila** está bem.
   - Abre a mesma sala noutro browser: se a jogada aparece logo no outro, o **Reverb** está bem. (Se demorar uns segundos, o WebSocket falhou e a mesa está a usar a atualização periódica: revê `REVERB_PUBLIC_HOST` e o domínio do serviço `reverb`.)
   - Cria uma conta e pede "Esqueci-me": confirma que o email chega.
   - Carrega em **Jogar agora** em dois browsers: ao fim de 30 s entram os dois na mesma mesa, com bots nos lugares que faltam.

### Deploys automáticos

Em **Configuration → General**, ativa **Auto Deploy**. Com o repositório público, o Coolify verifica a `main`; para deploy imediato a cada merge, adiciona o webhook que o Coolify indica em **Webhooks** nas definições do repositório no GitHub.

## 5. Depois de publicar

- **Cópias de segurança:** em **Scheduled Tasks** do recurso, cria uma tarefa diária no serviço `mysql`:
  `sh -c 'mysqldump -u root -p"$MYSQL_ROOT_PASSWORD" --single-transaction truco | gzip > /var/lib/mysql/backup-$(date +%a).sql.gz'`
  Fica uma cópia por dia da semana dentro do volume. Para guardar fora da VPS, usa a opção S3 do Coolify.
- **Logs:** cada serviço mostra os seus em **Logs**. Erros do Laravel vão para lá (`LOG_CHANNEL=stderr`).
- **Comandos:** em **Terminal**, escolhe o serviço `app` e corre, por exemplo, `php artisan tinker`.
- **Atualizar regras ou textos:** é só fazer merge na `main` e novo deploy. As mesas a decorrer ficam no Redis e sobrevivem ao deploy.

## Problemas comuns

| Sintoma | Causa provável |
|---|---|
| Página abre mas sem estilos | `APP_URL` com `http://` em vez de `https://` |
| Bots não jogam | Serviço `queue` parado: vê os logs dele |
| "Jogar agora" demora mais do que 30 s | Serviço `scheduler` parado (a fila só anda quando o ecrã de procura pergunta o estado) |
| Jogadas só aparecem passados segundos | WebSocket sem ligação: `REVERB_PUBLIC_HOST` errado, falta o domínio no serviço `reverb`, ou não foi marcado como Build Variable |
| Erro 419 ao submeter formulários | `APP_URL` não coincide com o domínio aberto no browser |
| "Demasiados pedidos" ao jogar | Limites em `AppServiceProvider::configureRateLimiting()` |

## PWA (instalar no telemóvel)

- O manifest está em `public/manifest.webmanifest` e os ícones em `public/icons/`. Para trocar o nome curto ("Truco") ou o ícone, basta mudar esses ficheiros (e `apple-mobile-web-app-title` em `resources/views/app.blade.php`).
- O service worker vem de `resources/pwa/sw.js` e é servido pela rota `/sw.js`. A versão muda sozinha a cada build (hash do `public/build/manifest.json`), por isso cada deploy faz aparecer o aviso "Há uma nova versão do jogo".
- Só ficheiros estáticos vão para a cache. Páginas, estado da mesa e WebSockets vão sempre à rede.
- O service worker só funciona com HTTPS (ou em `localhost`) e só é registado no build de produção (`npm run build`), não com `npm run dev`.

## Notificações push

- Ligam-se com `VAPID_PUBLIC_KEY` e `VAPID_PRIVATE_KEY` (gerar com `php artisan truco:push-chaves`). São variáveis normais, não de build: basta um **Redeploy** depois de as pôr.
- O jogador liga-as num botão (ecrã da fila, sala de espera ou o sino 🔔 no topo da mesa). Nunca se pede permissão ao abrir o site. Convidados também podem.
- Avisos: "É a tua vez" (só se não estiver a olhar para a mesa há 20 s), "A partida começou" e "Encontrámos partida". O mesmo jogador não recebe mais de um aviso por mesa a cada 30 s.
- Com notificações ligadas, quem sai do ecrã da fila continua nela até 3 minutos (`TRUCO_PUSH_QUEUE_EXPIRE`).
- O envio corre no serviço `queue`. Se as notificações não chegam, vê os logs dele.
- iPhone: só com o jogo instalado no ecrã principal (iOS 16.4 ou mais recente) e aberto a partir do ícone.
- Em `npm run dev` não há service worker, por isso não há notificações: testar com `npm run build`.

