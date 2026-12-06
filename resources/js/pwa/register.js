import { reactive } from 'vue';

// Estado partilhado do PWA, lido pelo componente PwaPrompt.
export const pwa = reactive({
    // Há uma versão nova do site à espera de ser ativada.
    updateReady: false,
    // Evento guardado do Chrome/Android para mostrar o botão "Instalar".
    installEvent: null,
});

let waitingWorker = null;
// Só recarrega a página quando o jogador pediu a atualização (nunca a meio de um jogo sem aviso).
let updateRequested = false;

function markWaiting(worker) {
    waitingWorker = worker;
    pwa.updateReady = true;
}

// Ativa a versão nova; a página recarrega quando o novo service worker assume.
export function applyUpdate() {
    if (!waitingWorker) {
        window.location.reload();
        return;
    }
    updateRequested = true;
    waitingWorker.postMessage({ type: 'SKIP_WAITING' });
}

export async function promptInstall() {
    const event = pwa.installEvent;
    if (!event) {
        return;
    }
    pwa.installEvent = null;
    event.prompt();
    await event.userChoice.catch(() => null);
}

export function registerPwa() {
    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        pwa.installEvent = event;
    });
    window.addEventListener('appinstalled', () => {
        pwa.installEvent = null;
    });

    // Em desenvolvimento (vite dev) não há service worker: evita caches estranhas.
    if (!import.meta.env.PROD || !('serviceWorker' in navigator)) {
        return;
    }

    window.addEventListener('load', async () => {
        let registration;
        try {
            registration = await navigator.serviceWorker.register('/sw.js', { scope: '/' });
        } catch {
            return; // Sem service worker o site funciona na mesma.
        }

        // Já havia uma versão nova à espera (por exemplo, de outra aba).
        if (registration.waiting && navigator.serviceWorker.controller) {
            markWaiting(registration.waiting);
        }

        registration.addEventListener('updatefound', () => {
            const worker = registration.installing;
            worker?.addEventListener('statechange', () => {
                // Só avisa se já havia uma versão antiga a controlar a página
                // (na primeira instalação não há nada para atualizar).
                if (worker.state === 'installed' && navigator.serviceWorker.controller) {
                    markWaiting(worker);
                }
            });
        });

        let reloading = false;
        navigator.serviceWorker.addEventListener('controllerchange', () => {
            if (updateRequested && !reloading) {
                reloading = true;
                window.location.reload();
            }
        });

        // Jogos longos: verifica de hora a hora se saiu versão nova.
        setInterval(() => registration.update().catch(() => {}), 60 * 60 * 1000);
    });
}
