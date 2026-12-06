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
