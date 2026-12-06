import '../css/app.css';
import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import PwaPrompt from './components/PwaPrompt.vue';
import { registerPwa } from './pwa/register.js';
import { initPush } from './pwa/push.js';

// PWA: service worker (só em produção) e botão "Instalar".
registerPwa();

// Ligação em tempo real ao Reverb. Se não houver configuração, a mesa
// continua a funcionar com atualização periódica.
if (import.meta.env.VITE_REVERB_APP_KEY) {
    window.Pusher = Pusher;
    window.Echo = new Echo({
        broadcaster: 'reverb',
        key: import.meta.env.VITE_REVERB_APP_KEY,
        wsHost: import.meta.env.VITE_REVERB_HOST,
        wsPort: import.meta.env.VITE_REVERB_PORT ?? 80,
        wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,
        forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',
        enabledTransports: ['ws', 'wss'],
    });
}

createInertiaApp({
    title: (title) => (title ? `${title} · Truco Paulista` : 'Truco Paulista'),
    resolve: (name) => {
        const pages = import.meta.glob('./pages/**/*.vue', { eager: true });
        return pages[`./pages/${name}.vue`];
    },
    setup({ el, App, props, plugin }) {
        // Notificações push: só descobre o estado; pedir permissão fica para um clique do jogador.
        initPush(props.initialPage.props.push?.publicKey ?? null).catch(() => {});

        createApp({ render: () => [h(App, props), h(PwaPrompt)] })
            .use(plugin)
            .mount(el);
    },
    progress: { color: '#facc15' },
});
