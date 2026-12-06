import { reactive } from 'vue';

/**
 * Notificações push. Regras:
 * - Só pede permissão quando o jogador carrega num botão (nunca ao abrir o site).
 * - Funciona também para convidados: o aparelho fica ligado ao jogador da sessão.
 * - No iPhone só funciona com o jogo instalado no ecrã principal (iOS 16.4+).
 */
export const push = reactive({
    // 'unsupported' | 'ios-install' | 'denied' | 'off' | 'on'
    status: 'unsupported',
    busy: false,
    error: null,
});

let publicKey = null;

// Erro com mensagem do nosso servidor (já em português).
class ServerError extends Error {}

const isIos = () => /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
const isStandalone = () => window.matchMedia?.('(display-mode: standalone)').matches || navigator.standalone === true;

function supported() {
    return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
}

function keyToBytes(base64) {
    const padded = (base64 + '='.repeat((4 - (base64.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
    return Uint8Array.from(atob(padded), (c) => c.charCodeAt(0));
}

function csrf() {
    return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
}

async function send(method, body) {
    const response = await fetch('/push/subscricao', {
        method,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() },
        body: JSON.stringify(body),
    });
    if (!response.ok) {
        const data = await response.json().catch(() => ({}));
        throw new ServerError(data.message ?? 'Não foi possível ligar as notificações.');
    }
}

async function registration() {
    // Em desenvolvimento não há service worker (só com npm run build).
    return navigator.serviceWorker.getRegistration('/');
}

async function saveSubscription(subscription, welcome = false) {
    const data = subscription.toJSON();
    await send('POST', {
        endpoint: data.endpoint,
        keys: data.keys,
        contentEncoding: (PushManager.supportedContentEncodings ?? ['aes128gcm']).includes('aes128gcm') ? 'aes128gcm' : 'aesgcm',
        welcome,
    });
}

/**
 * Chamado ao abrir o site com a chave pública do servidor. Não pede nada ao
 * jogador: só descobre o estado e, se as notificações já estavam ligadas,
 * volta a ligar este aparelho ao jogador da sessão (ex.: depois de entrar na conta).
 */
export async function initPush(key) {
    publicKey = key;
    if (!key) {
        push.status = 'unsupported';
        return;
    }
    if (!supported()) {
        push.status = isIos() && !isStandalone() ? 'ios-install' : 'unsupported';
        return;
    }
    if (Notification.permission === 'denied') {
        push.status = 'denied';
        return;
    }

    const reg = await registration().catch(() => null);
    if (!reg) {
        // Primeira visita: o service worker ainda está a instalar (só existe no build de produção).
        push.status = import.meta.env.PROD ? 'off' : 'unsupported';
        return;
    }
    const subscription = await reg.pushManager.getSubscription();
    push.status = subscription && Notification.permission === 'granted' ? 'on' : 'off';
    if (push.status === 'on') {
        saveSubscription(subscription).catch(() => {});
    }
}

/** Ligar: pede permissão (tem de vir de um clique) e regista este aparelho. */
export async function enablePush() {
    if (push.busy || !publicKey) return;
    push.busy = true;
    push.error = null;
    try {
        const permission = await Notification.requestPermission();
        if (permission !== 'granted') {
            push.status = permission === 'denied' ? 'denied' : 'off';
            return;
        }
        const reg = (await registration()) ?? (await navigator.serviceWorker.ready);
        const subscription =
            (await reg.pushManager.getSubscription()) ??
            (await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyToBytes(publicKey) }));
        await saveSubscription(subscription, true);
        push.status = 'on';
    } catch (e) {
        // Erros do browser vêm em inglês e pouco úteis: mostra uma mensagem simples.
        push.error = e instanceof ServerError ? e.message : 'Não foi possível ligar as notificações neste browser.';
    } finally {
        push.busy = false;
    }
}

/** Desligar neste aparelho. */
export async function disablePush() {
    if (push.busy) return;
    push.busy = true;
    push.error = null;
    try {
        const reg = await registration();
        const subscription = await reg?.pushManager.getSubscription();
        if (subscription) {
            await send('DELETE', { endpoint: subscription.endpoint }).catch(() => {});
            await subscription.unsubscribe();
        }
        push.status = 'off';
    } finally {
        push.busy = false;
    }
}
