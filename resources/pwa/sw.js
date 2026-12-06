/*
 * Service worker do Truco Paulista.
 *
 * Servido pela rota /sw.js (PwaController), que troca __VERSION__ e __PRECACHE__
 * pelos valores do build atual. Regras:
 * - Só guarda em cache ficheiros estáticos: /build/* (JS/CSS com hash), /icons/*,
 *   o manifest e a página offline.
 * - NUNCA guarda páginas Inertia, estado da mesa, pedidos POST nem WebSockets.
 *   Esses vão sempre à rede.
 * - Uma versão nova fica à espera até o jogador carregar em "Atualizar"
 *   (mensagem SKIP_WAITING enviada pelo aviso no site).
 */
const VERSION = '__VERSION__';
const CACHE = `truco-${VERSION}`;
const OFFLINE_URL = '/offline.html';
const PRECACHE = [OFFLINE_URL, '/manifest.webmanifest', '/icons/icon-192.png', ...__PRECACHE__];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(PRECACHE)));
});

self.addEventListener('activate', (event) => {
    // Apaga caches de versões antigas.
    event.waitUntil(
        caches
            .keys()
            .then((keys) => Promise.all(keys.filter((key) => key.startsWith('truco-') && key !== CACHE).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('message', (event) => {
    if (event.data?.type === 'SKIP_WAITING') {
        self.skipWaiting();
    }
});

function isStatic(url) {
    return url.pathname.startsWith('/build/') || url.pathname.startsWith('/icons/') || url.pathname === '/manifest.webmanifest';
}

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) {
        return; // Reverb, fontes externas, etc.: nada a ver connosco.
    }

    // Navegação (abrir uma página): sempre rede. Sem rede, mostra a página offline.
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match(OFFLINE_URL)));
        return;
    }

    // Ficheiros estáticos com hash: primeiro a cache, depois a rede (e guarda).
    if (isStatic(url)) {
        event.respondWith(
            caches.match(request).then(
                (cached) =>
                    cached ??
                    fetch(request).then((response) => {
                        if (response.ok) {
                            const copy = response.clone();
                            caches.open(CACHE).then((cache) => cache.put(request, copy));
                        }
                        return response;
                    }),
            ),
        );
    }

    // Tudo o resto (pedidos Inertia, /estado, /fila/estado...) segue para a rede sem cache.
});

// ----------------------------------------------------------------------
// Notificações push ("é a tua vez", "encontrámos partida"...).
// A mensagem chega cifrada do servidor e só traz título, texto e link:
// nunca cartas.
// ----------------------------------------------------------------------

self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data?.json() ?? {};
    } catch {
        data = { body: event.data?.text() };
    }
    const url = new URL(data.url ?? '/', self.location.origin);

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clients) => {
            // O jogador já está a olhar para esta página: não é preciso avisar.
            const watching = clients.some((client) => client.focused && new URL(client.url).pathname === url.pathname);
            if (watching) {
                return undefined;
            }

            return self.registration.showNotification(data.title ?? 'Truco Paulista', {
                body: data.body ?? '',
                icon: '/icons/icon-192.png',
                badge: '/icons/icon-192.png',
                // Avisos da mesma mesa substituem-se uns aos outros, sem encher a gaveta.
                tag: data.tag ?? 'truco',
                renotify: true,
                vibrate: [150, 80, 150],
                data: { url: url.pathname },
            });
        }),
    );
});

// Tocar na notificação: abre a mesa (reaproveita uma janela do jogo, se houver).
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const target = new URL(event.notification.data?.url ?? '/', self.location.origin).href;

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(async (clients) => {
            const same = clients.find((client) => client.url === target);
            if (same) {
                return same.focus();
            }
            const any = clients.find((client) => new URL(client.url).origin === self.location.origin);
            if (any) {
                await any.focus();
                return any.navigate(target).catch(() => self.clients.openWindow(target));
            }
            return self.clients.openWindow(target);
        }),
    );
});

// O browser renovou a subscrição sozinho: subscreve outra vez. O servidor fica
// a saber da nova na próxima vez que o jogo abrir (initPush envia-a, com a
// proteção CSRF normal, que o service worker não tem).
self.addEventListener('pushsubscriptionchange', (event) => {
    const options = event.oldSubscription?.options;
    if (!options?.applicationServerKey) {
        return;
    }
    event.waitUntil(self.registration.pushManager.subscribe(options).catch(() => undefined));
});
