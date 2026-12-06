<script setup>
import { Head, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import PushToggle from '../components/PushToggle.vue';

const props = defineProps({ initialStatus: { type: Object, required: true } });

const status = ref(props.initialStatus);
// O relógio conta no browser a partir do tempo que o servidor já contou.
const startedAt = Date.now() - (props.initialStatus.waited ?? 0) * 1000;
const now = ref(Date.now());
const leaving = ref(false);

const waited = computed(() => Math.max(0, Math.floor((now.value - startedAt) / 1000)));
const clock = computed(() => {
    const m = Math.floor(waited.value / 60);
    const s = String(waited.value % 60).padStart(2, '0');
    return `${m}:${s}`;
});
const fillAfter = computed(() => status.value.fillAfter ?? 30);
const botsIn = computed(() => Math.max(0, fillAfter.value - waited.value));

function goToRoom(code) {
    if (leaving.value) return;
    leaving.value = true;
    router.visit(`/s/${code}`);
}

async function refresh() {
    try {
        // Ecrã escondido (outra app): o servidor manda notificação quando houver mesa.
        const hidden = document.visibilityState === 'hidden' ? '?oculto=1' : '';
        const response = await fetch(`/fila/estado${hidden}`, { headers: { Accept: 'application/json' } });
        if (!response.ok) return;
        const data = await response.json();
        if (data.status === 'found') goToRoom(data.room);
        else if (data.status === 'none') router.visit('/');
        else status.value = data;
    } catch {
        // Sem rede: tenta outra vez na próxima volta.
    }
}

function cancel() {
    leaving.value = true;
    router.delete('/fila');
}

let poll = null;
let tick = null;
const channelName = `fila.${props.initialStatus.token}`;

onMounted(() => {
    // Aviso em tempo real pelo canal secreto; o pedido a cada 3 s mantém o
    // lugar na fila e serve de rede de segurança se o WebSocket cair.
    window.Echo?.channel(channelName).listen('.fila.encontrada', (e) => goToRoom(e.room));
    poll = setInterval(refresh, 3000);
    tick = setInterval(() => (now.value = Date.now()), 1000);
    document.addEventListener('visibilitychange', onVisibility);
});

// De volta ao ecrã da fila: pergunta logo se já há mesa.
function onVisibility() {
    if (!document.hidden) refresh();
}

onBeforeUnmount(() => {
    clearInterval(poll);
    clearInterval(tick);
    document.removeEventListener('visibilitychange', onVisibility);
    window.Echo?.leave(channelName);
});
</script>

<template>
    <Head title="À procura de partida" />
    <main class="mx-auto flex min-h-screen max-w-md flex-col items-center justify-center px-4 py-8 text-center">
        <div class="relative flex h-32 w-32 items-center justify-center">
            <span class="absolute inset-0 animate-ping rounded-full bg-amber-400/20"></span>
            <span class="absolute inset-3 rounded-full bg-emerald-900 ring-2 ring-amber-400"></span>
            <span class="relative text-5xl">🃏</span>
        </div>

        <h1 class="mt-8 text-2xl font-black text-amber-300">À procura de partida</h1>
        <p class="mt-2 font-mono text-4xl font-bold tabular-nums">{{ clock }}</p>

        <ul class="mt-6 w-full space-y-2 rounded-2xl bg-emerald-900/60 p-4 text-sm text-emerald-100 ring-1 ring-emerald-700">
            <li>
                {{ status.inQueue ?? 1 }} {{ (status.inQueue ?? 1) === 1 ? 'pessoa' : 'pessoas' }} na fila
            </li>
            <li v-if="status.margin">A juntar com quem tem até ±{{ status.margin }} pontos de diferença</li>
            <li v-if="botsIn > 0">Se faltar gente, os bots completam a mesa daqui a {{ botsIn }} s</li>
            <li v-else>A preparar a mesa…</li>
        </ul>

        <PushToggle class="mt-4" text="Avisa-me no telemóvel quando encontrar partida." />

        <button
            :disabled="leaving"
            class="mt-8 rounded-lg bg-emerald-800 px-6 py-3 font-bold text-white ring-1 ring-emerald-600 hover:bg-emerald-700 disabled:opacity-50"
            @click="cancel"
        >
            Cancelar
        </button>
    </main>
</template>
