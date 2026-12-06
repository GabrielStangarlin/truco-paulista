<script setup>
import { computed, onMounted, onBeforeUnmount, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import PlayingCard from '../components/PlayingCard.vue';
import PushToggle from '../components/PushToggle.vue';
import TableChat from '../components/TableChat.vue';
import { useSounds } from '../composables/useSounds';

const props = defineProps({
    initialState: { type: Object, required: true },
    emojis: { type: Array, default: () => [] },
});

const { muted, play, toggleMute } = useSounds();

const page = usePage();
const state = ref(props.initialState);
const error = ref(null);
const toast = ref(null);
const busy = ref(false);
const copied = ref(false);
const coverMode = ref(false);
const shownRound = ref(null);
let shownRoundTimer = null;

const game = computed(() => state.value.game);
const mySeat = computed(() => state.value.mySeat);
const seated = computed(() => mySeat.value !== null);
// Pontos de ranking ganhos ou perdidos no fim da partida (só para contas que estavam desde o início).
const myRatingChange = computed(() => (seated.value ? (game.value?.ratingChanges?.[mySeat.value] ?? null) : null));
// XP, nível, missões e conquistas ganhas nesta partida (o servidor só envia as de quem está a ver).
const myProgress = computed(() => (seated.value ? (game.value?.progress ?? null) : null));
const myTeam = computed(() => (seated.value ? mySeat.value % 2 : 0));
const shareUrl = computed(() => window.location.origin + `/s/${state.value.code}`);
const actions = computed(() => game.value?.actions ?? []);

// ------------------------------------------------------------------
// Sincronização com o servidor
// ------------------------------------------------------------------

async function refresh() {
    // Com a aba escondida o servidor sabe que não estás a olhar e pode mandar a notificação "é a tua vez".
    const hidden = document.visibilityState === 'hidden' ? '?oculto=1' : '';
    const response = await fetch(`/s/${state.value.code}/estado${hidden}`, { headers: { Accept: 'application/json' } });
    if (!response.ok) return;
    const data = await response.json();
    // Mensagens que não chegaram em tempo real (ex.: WebSocket em baixo).
    (data.chat ?? []).forEach(receive);
    if (data.version >= state.value.version) state.value = data;
}

let poll = null;
let channel = null;

onMounted(() => {
    if (window.Echo) {
        channel = window.Echo.channel(`room.${state.value.code}`);
        channel.listen('.room.updated', (e) => {
            if (e.version > state.value.version) refresh();
        });
        channel.listen('.chat.message', (e) => receive(e.message));
    }
    // Rede de segurança caso o WebSocket caia.
    poll = setInterval(refresh, window.Echo ? 8000 : 2000);
});

onBeforeUnmount(() => {
    clearInterval(poll);
    window.Echo?.leave(`room.${state.value.code}`);
    stopTitleFlash();
    document.removeEventListener('visibilitychange', onVisibility);
});

async function post(url, body = {}) {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
        },
        body: JSON.stringify(body),
    });
    return { response, data: await response.json() };
}

// ------------------------------------------------------------------
// Conversa da mesa
// ------------------------------------------------------------------

const chat = ref(props.initialState.chat ?? []);
const chatOpen = ref(false);
const unread = ref(0);
const chatSending = ref(false);
const chatError = ref(null);
const bubbles = ref({}); // lugar -> última mensagem, mostrada uns segundos junto ao jogador
const bubbleTimers = {};

function receive(message) {
    // Falas dos bots só aparecem no balão: não entram no histórico da conversa.
    const botTalk = message.kind === 'bot';
    if (botTalk ? bubbles.value[message.seat]?.id === message.id : chat.value.some((m) => m.id === message.id)) return;
    if (!botTalk) chat.value = [...chat.value, message].slice(-30);

    bubbles.value = { ...bubbles.value, [message.seat]: message };
    clearTimeout(bubbleTimers[message.seat]);
    bubbleTimers[message.seat] = setTimeout(() => {
        if (bubbles.value[message.seat]?.id !== message.id) return;
        const next = { ...bubbles.value };
        delete next[message.seat];
        bubbles.value = next;
    }, botTalk ? 4500 : 4000);

    // Sem som nas falas dos bots: a jogada já tem o seu som.
    if (!botTalk && message.seat !== mySeat.value) {
        play('chat');
        if (!chatOpen.value) unread.value++;
    }
}

async function sendChat(kind, body) {
    if (chatSending.value) return;
    chatSending.value = true;
    chatError.value = null;
    try {
        const { response, data } = await post(`/s/${state.value.code}/conversa`, { kind, body });
        if (response.ok) {
            receive(data.message);
        } else {
            chatError.value = data.message ?? 'Não foi possível enviar.';
            setTimeout(() => (chatError.value = null), 4000);
        }
    } finally {
        chatSending.value = false;
    }
}

function openChat() {
    chatOpen.value = true;
    unread.value = 0;
}

async function act(action, card = null) {
    if (busy.value) return;
    busy.value = true;
    error.value = null;
    try {
        const { response, data } = await post(`/s/${state.value.code}/jogada`, { action, card });
        if (!response.ok) {
            error.value = data.message ?? 'Não foi possível fazer a jogada.';
            await refresh();
        } else {
            state.value = data;
        }
    } finally {
        busy.value = false;
    }
}

function playCard(card) {
    act(coverMode.value && actions.value.includes('cover') ? 'cover' : 'play', card);
    coverMode.value = false;
}

// Voltar ao lugar quando um bot estava a jogar por mim.
async function rejoin() {
    const { response, data } = await post(`/s/${state.value.code}/voltar`);
    if (response.ok) state.value = data;
}

function leave() {
    const message = game.value
        ? 'Sair da mesa? Um bot joga no teu lugar até voltares pelo link da sala.'
        : 'Sair da sala?';
    if (window.confirm(message)) router.post(`/s/${state.value.code}/sair`);
}

// ------------------------------------------------------------------
// Sala de espera
// ------------------------------------------------------------------

const joinForm = useForm({ name: page.props.playerName ?? '', seat: null });

function join(seat = null) {
    joinForm.seat = seat;
    joinForm.post(`/s/${state.value.code}/entrar`, { onSuccess: () => (state.value = page.props.initialState) });
}

function moveTo(seat) {
    router.post(`/s/${state.value.code}/lugar`, { seat }, { onSuccess: () => (state.value = page.props.initialState) });
}

// Opções da sala (só o anfitrião muda; o servidor confirma).
const optionsBusy = ref(false);
const levels = [
    { value: 'facil', label: 'Fácil' },
    { value: 'medio', label: 'Médio' },
    { value: 'dificil', label: 'Difícil' },
];

async function setOption(changes) {
    if (optionsBusy.value || !state.value.isHost) return;
    optionsBusy.value = true;
    error.value = null;
    try {
        const { response, data } = await post(`/s/${state.value.code}/opcoes`, changes);
        if (response.ok) state.value = data;
        else error.value = data.message ?? 'Não foi possível mudar as opções.';
    } finally {
        optionsBusy.value = false;
    }
}

function start() {
    router.post(`/s/${state.value.code}/comecar`, {}, { onSuccess: () => (state.value = page.props.initialState) });
}

async function copyLink() {
    await navigator.clipboard?.writeText(shareUrl.value);
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
}

// ------------------------------------------------------------------
// Mesa
// ------------------------------------------------------------------

// Posição na mesa relativa a mim: eu em baixo, parceiro em cima.
function position(seat) {
    const base = seated.value ? mySeat.value : 0;
    return ['bottom', 'right', 'top', 'left'][(seat - base + 4) % 4];
}

function seatAt(pos) {
    const base = seated.value ? mySeat.value : 0;
    const offset = { bottom: 0, right: 1, top: 2, left: 3 }[pos];
    return (base + offset) % 4;
}

function playerName(seat) {
    return state.value.seats[seat]?.name ?? 'Livre';
}

function seatLabel(seat) {
    const player = state.value.seats[seat];
    if (!player) return 'Livre';
    if (player.away) return `🤖 ${player.name} (ausente)`;
    return (player.bot ? '🤖 ' : '') + player.name;
}

function teamLabel(team) {
    return team === myTeam.value ? 'Nós' : 'Eles';
}

const raiseLabel = (name) => (name ? name.toUpperCase() + '!' : '');

// A última vaza fica na mesa uns segundos depois de fechar, para se ver quem ganhou.
watch(
    () => game.value?.lastRound?.id,
    (id, old) => {
        if (!id || id === old || old === undefined) return;
        shownRound.value = game.value.lastRound;
        clearTimeout(shownRoundTimer);
        shownRoundTimer = setTimeout(() => (shownRound.value = null), 2500);
    },
);

// Mal alguém joga a carta seguinte, a mesa passa a mostrar a vaza nova.
watch(
    () => game.value?.table?.length,
    (length) => {
        if (length > 0) shownRound.value = null;
    },
);

const showingLastRound = computed(() => shownRound.value !== null && (game.value?.table ?? []).length === 0);

const tablePlays = computed(() => {
    const plays = {};
    const source = showingLastRound.value ? shownRound.value.plays : (game.value?.table ?? []);
    for (const play of source) {
        plays[position(play.seat)] = {
            card: play.covered ? null : play.card,
            covered: play.covered,
            winner: showingLastRound.value && play.seat === shownRound.value.winnerSeat,
        };
    }
    return plays;
});

const lastRoundText = computed(() => {
    if (!showingLastRound.value) return '';
    const team = shownRound.value.winnerTeam;
    if (team === null) return 'Cangou! Vaza empatada';
    return `${playerName(shownRound.value.winnerSeat)} fez a vaza`;
});

const roundMarks = computed(() => {
    const rounds = game.value?.rounds ?? [];
    return [0, 1, 2].map((i) => {
        if (!rounds[i]) return 'bg-emerald-950/60';
        if (rounds[i].winnerTeam === null) return 'bg-slate-300';
        return rounds[i].winnerTeam === myTeam.value ? 'bg-amber-400' : 'bg-red-500';
    });
});

const statusText = computed(() => {
    const g = game.value;
    if (!g) return '';
    if (g.status === 'finished') return g.winnerTeam === myTeam.value ? 'Vitória! 🎉' : 'Derrota.';
    if (g.eleven && !g.eleven.decided) return `Mão de onze: ${teamLabel(g.eleven.team).toLowerCase()} decidem se jogam`;
    if (g.pending) return `${playerName(g.pending.seat)} pediu ${g.nextRaise?.toUpperCase()}!`;
    if (g.turn === mySeat.value) return 'É a tua vez';
    return `Vez de ${playerName(g.turn)}`;
});

// Aviso curto quando uma mão termina.
watch(
    () => game.value?.lastHand?.number,
    (number, old) => {
        const last = game.value?.lastHand;
        if (!number || number === old || !last) return;
        const reasons = { run: ' (correram)', eleven_run: ' (correram da mão de onze)', rounds: '', tie: '' };
        toast.value =
            last.winnerTeam === null
                ? 'Mão empatada, ninguém pontua.'
                : `${teamLabel(last.winnerTeam)} ${last.winnerTeam === myTeam.value ? 'ganhamos' : 'ganharam'} ${last.points} ponto${last.points > 1 ? 's' : ''}${reasons[last.reason] ?? ''}`;
        setTimeout(() => (toast.value = null), 3500);

        if (last.reason === 'run' || last.reason === 'eleven_run') play('run');
        setTimeout(() => play(last.winnerTeam === myTeam.value ? 'handWon' : 'handLost'), 300);
    },
);

// ------------------------------------------------------------------
// Animações, sons e avisos
// ------------------------------------------------------------------

// Para onde vão as cartas quando a vaza é recolhida: para quem a ganhou.
const collectTo = ref(null);
let collectTimer = null;

watch(shownRound, (round, old) => {
    if (round) {
        clearTimeout(collectTimer);
        collectTo.value = round.winnerSeat === null || round.winnerSeat === undefined ? 'center' : position(round.winnerSeat);
        play('card');
        if (round.winnerTeam !== null) setTimeout(() => play(round.winnerTeam === myTeam.value ? 'roundWon' : 'roundLost'), 250);
    } else if (old) {
        // Deixa acabar a animação de recolha antes de voltar ao normal.
        collectTimer = setTimeout(() => (collectTo.value = null), 700);
    }
});

function enterClass(pos) {
    return `from-${pos}`;
}

function leaveClass() {
    return collectTo.value ? `collect-${collectTo.value}` : 'card-out';
}

// Uma carta nova na mesa faz som.
watch(
    () => game.value?.table?.length ?? 0,
    (length, old) => {
        if (length > old) play('card');
    },
);

// Mão nova: som de baralhar e cartas a chegar uma a uma.
watch(
    () => game.value?.handNumber,
    (number, old) => {
        if (number && number !== old) play('deal');
    },
);

// "É a tua vez": som, vibração no telemóvel e título da aba a piscar se estiveres noutra aba.
const myMove = computed(() => actions.value.some((a) => ['play', 'accept', 'eleven_play'].includes(a)));

let titleTimer = null;
let baseTitle = null;

function flashTitle() {
    if (!document.hidden || titleTimer) return;
    baseTitle = document.title;
    let on = false;
    titleTimer = setInterval(() => {
        on = !on;
        document.title = on ? '🔔 É a tua vez!' : baseTitle;
    }, 1000);
}

function stopTitleFlash() {
    if (!titleTimer) return;
    clearInterval(titleTimer);
    titleTimer = null;
    document.title = baseTitle;
}

function onVisibility() {
    if (document.hidden) return;
    stopTitleFlash();
    // De volta à mesa (ex.: depois de tocar na notificação): atualiza logo.
    refresh();
}
document.addEventListener('visibilitychange', onVisibility);

watch(myMove, (now, before) => {
    if (!now) return stopTitleFlash();
    if (before) return;
    play('turn');
    navigator.vibrate?.(150);
    flashTitle();
});

// Pedidos de truco, seis, nove e doze: grito grande no meio da mesa.
const RAISE_LEVEL = { 3: 1, 6: 2, 9: 3, 12: 4 };
const raiseBanner = ref(null);
let raiseTimer = null;

watch(
    () => {
        const g = game.value;
        return g?.pending ? `${g.handNumber}:${g.pending.seat}:${g.pending.to}` : null;
    },
    (key, old) => {
        if (!key || key === old) return;
        const g = game.value;
        const level = RAISE_LEVEL[g.pending.to] ?? 1;
        raiseBanner.value = {
            key,
            who: g.pending.seat === mySeat.value ? 'Tu' : playerName(g.pending.seat),
            call: raiseLabel(g.nextRaise),
            level,
            mine: g.pending.team === myTeam.value,
        };
        play('truco', level);
        if (g.pending.team !== myTeam.value) navigator.vibrate?.([100, 60, 100]);
        clearTimeout(raiseTimer);
        raiseTimer = setTimeout(() => (raiseBanner.value = null), 1800);
    },
);

// Pedido aceite: a mão passa a valer mais.
watch(
    () => [game.value?.handNumber, game.value?.value, game.value?.pending],
    ([hand, value, pending], [oldHand, oldValue]) => {
        if (hand !== oldHand || pending || !oldValue || value <= oldValue) return;
        clearTimeout(raiseTimer);
        raiseBanner.value = { key: `aceite-${hand}-${value}`, who: null, call: `Aceite! Vale ${value}`, level: 0, mine: false };
        raiseTimer = setTimeout(() => (raiseBanner.value = null), 1400);
        play('accept');
    },
);

const raiseColors = ['bg-emerald-500 text-emerald-950', 'bg-red-600', 'bg-orange-500', 'bg-fuchsia-600', 'bg-violet-800'];
</script>

<template>
    <Head :title="`Sala ${state.code}`" />

    <main class="mx-auto flex min-h-dvh max-w-3xl flex-col px-2 py-2 sm:px-4 sm:py-4">
        <header class="flex items-center justify-between gap-2 px-1">
            <a href="/" class="text-lg font-black text-amber-300">🃏 Truco</a>
            <div class="flex items-center gap-1.5 sm:gap-2">
                <button
                    class="rounded-full bg-black/30 px-2.5 py-1 text-sm ring-1 ring-emerald-700 hover:bg-black/50"
                    :aria-label="muted ? 'Ligar o som' : 'Desligar o som'"
                    :title="muted ? 'Ligar o som' : 'Desligar o som'"
                    @click="toggleMute"
                >
                    {{ muted ? '🔇' : '🔊' }}
                </button>
                <button class="rounded-full bg-emerald-900 px-3 py-1 text-xs ring-1 ring-emerald-700 hover:bg-emerald-800" @click="copyLink">
                    {{ copied ? 'Link copiado!' : `Sala ${state.code}` }}<span class="hidden sm:inline">{{ copied ? '' : ' · copiar link' }}</span>
                </button>
                <button
                    v-if="state.isHost && game"
                    class="rounded-full bg-black/30 px-2.5 py-1 text-sm ring-1 ring-emerald-700 hover:bg-black/50"
                    :aria-label="state.options.botTalk ? 'Calar os bots' : 'Deixar os bots falar'"
                    :title="state.options.botTalk ? 'Calar os bots' : 'Deixar os bots falar'"
                    :disabled="optionsBusy"
                    @click="setOption({ bot_talk: !state.options.botTalk })"
                >
                    {{ state.options.botTalk ? '💬' : '🤐' }}
                </button>
                <PushToggle v-if="seated" variant="icon" />
                <button v-if="seated && !state.away" class="rounded-full bg-black/30 px-3 py-1 text-xs ring-1 ring-emerald-700 hover:bg-black/50" @click="leave">
                    Sair
                </button>
            </div>
        </header>

        <div v-if="state.away" class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-lg bg-sky-500/20 px-4 py-2 text-sm text-sky-100 ring-1 ring-sky-400/50">
            <span>🤖 Um bot está a jogar por ti enquanto estiveste fora.</span>
            <button class="rounded-lg bg-amber-400 px-3 py-1 font-bold text-amber-950 hover:bg-amber-300" @click="rejoin">Voltar à mesa</button>
        </div>

        <div v-if="page.props.flash?.error || error" class="mt-3 rounded-lg bg-red-500/20 px-4 py-2 text-sm text-red-100">
            {{ error ?? page.props.flash.error }}
        </div>

        <!-- Entrar na sala -->
        <section v-if="!seated" class="mx-auto mt-10 w-full max-w-sm rounded-2xl bg-emerald-900/60 p-6 ring-1 ring-emerald-700">
            <h2 class="text-xl font-bold">Entrar na mesa</h2>
            <p class="mt-1 text-sm text-emerald-200/80">
                {{ game ? 'A partida já começou. Vais ficar no lugar de um bot.' : 'Escolhe um nome para te sentares.' }}
            </p>
            <form class="mt-4 space-y-3" @submit.prevent="join()">
                <p v-if="page.props.auth?.user" class="text-sm">
                    Vais sentar-te como <b class="text-amber-300">{{ page.props.auth.user.name }}</b>.
                </p>
                <input
                    v-else
                    v-model="joinForm.name"
                    maxlength="20"
                    required
                    placeholder="O teu nome"
                    class="w-full rounded-lg border-0 bg-emerald-950 px-3 py-2 ring-1 ring-emerald-700 focus:ring-2 focus:ring-amber-400"
                />
                <button class="w-full rounded-lg bg-amber-400 py-2 font-bold text-amber-950 hover:bg-amber-300" :disabled="joinForm.processing">
                    Sentar
                </button>
            </form>
        </section>

        <!-- Sala de espera -->
        <section v-else-if="!game" class="mt-6">
            <h2 class="text-center text-xl font-bold">Sala de espera</h2>
            <p class="mt-1 text-center text-sm text-emerald-200/80">
                Partilha o link. Lugares 1 e 3 jogam juntos contra 2 e 4. Os lugares vazios ficam com bots.
            </p>
            <div class="mx-auto mt-6 grid max-w-md grid-cols-2 gap-3">
                <div
                    v-for="(seat, i) in state.seats"
                    :key="i"
                    :class="[
                        'rounded-xl p-4 text-center ring-1',
                        i % 2 === 0 ? 'bg-amber-400/10 ring-amber-400/40' : 'bg-sky-400/10 ring-sky-400/40',
                    ]"
                >
                    <p class="text-xs uppercase tracking-wide text-emerald-200/70">Lugar {{ i + 1 }} · Equipa {{ i % 2 === 0 ? 'A' : 'B' }}</p>
                    <p class="mt-1 font-bold">{{ seat?.name ?? '—' }} <span v-if="i === mySeat" class="text-amber-300">(tu)</span></p>
                    <button v-if="!seat" class="mt-2 text-xs text-amber-300 underline" @click="moveTo(i)">Sentar aqui</button>
                </div>
            </div>
            <div v-if="state.isHost" class="mx-auto mt-6 max-w-md space-y-3 rounded-xl bg-emerald-900/60 p-4 ring-1 ring-emerald-700">
                <p class="text-sm font-semibold text-emerald-100">Opções da sala</p>
                <div class="grid grid-cols-3 gap-2">
                    <button
                        v-for="level in levels"
                        :key="level.value"
                        :disabled="optionsBusy"
                        :class="[
                            'rounded-lg px-2 py-1.5 text-sm font-bold ring-1 transition',
                            state.botLevel.value === level.value
                                ? 'bg-amber-400 text-amber-950 ring-amber-300'
                                : 'bg-emerald-950 text-emerald-100 ring-emerald-700 hover:ring-amber-400',
                        ]"
                        @click="setOption({ bot_level: level.value })"
                    >
                        Bots {{ level.label.toLowerCase() }}
                    </button>
                </div>
                <label class="flex cursor-pointer items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        :checked="state.options.botTalk"
                        :disabled="optionsBusy"
                        class="rounded border-emerald-700 bg-emerald-950 text-amber-400"
                        @change="setOption({ bot_talk: $event.target.checked })"
                    />
                    Bots falam na mesa
                </label>
                <label class="flex cursor-pointer items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        :checked="state.options.private"
                        :disabled="optionsBusy"
                        class="rounded border-emerald-700 bg-emerald-950 text-amber-400"
                        @change="setOption({ private: $event.target.checked })"
                    />
                    Sala privada (só entra quem tem o link)
                </label>
            </div>
            <p v-else class="mt-4 text-center text-xs text-emerald-200/70">
                Bots {{ state.botLevel.label.toLowerCase() }} · {{ state.options.botTalk ? 'com falas' : 'sem falas' }} ·
                {{ state.options.private ? 'sala privada' : 'sala aberta' }}
            </p>
            <div class="mt-6 text-center">
                <button
                    v-if="state.isHost"
                    class="rounded-lg bg-amber-400 px-6 py-3 font-bold text-amber-950 shadow hover:bg-amber-300"
                    @click="start"
                >
                    Começar partida
                </button>
                <p v-else class="text-sm text-emerald-200/80">À espera que o anfitrião comece…</p>
            </div>
            <PushToggle
                class="mx-auto mt-6 max-w-md"
                :text="state.isHost ? 'Avisa-me no telemóvel quando for a minha vez.' : 'Avisa-me no telemóvel quando a partida começar.'"
            />
        </section>

        <!-- Mesa de jogo -->
        <section v-else class="mt-2 flex flex-1 flex-col sm:mt-3">
            <!-- Placar -->
            <div class="flex items-center justify-between rounded-xl bg-emerald-900/70 px-3 py-1.5 ring-1 ring-emerald-700 sm:px-4 sm:py-2">
                <div class="text-center">
                    <p class="text-xs text-emerald-200/70">Nós</p>
                    <p class="text-2xl font-black text-amber-300">{{ game.score[myTeam] }}</p>
                </div>
                <div class="text-center text-sm">
                    <p :class="['font-semibold', myMove ? 'text-amber-300' : '']">{{ statusText }}</p>
                    <p class="text-xs text-emerald-200/70">
                        Mão vale <span :key="game.value" class="value-pop inline-block font-bold text-white">{{ game.value }}</span> ·
                        <span v-if="game.iron">mão de ferro · </span>
                        <span class="inline-flex gap-1 align-middle">
                            <span v-for="(mark, i) in roundMarks" :key="i" :class="['inline-block h-2.5 w-2.5 rounded-full transition-colors duration-500', mark]"></span>
                        </span>
                    </p>
                </div>
                <div class="text-center">
                    <p class="text-xs text-emerald-200/70">Eles</p>
                    <p class="text-2xl font-black text-red-300">{{ game.score[1 - myTeam] }}</p>
                </div>
            </div>

            <!-- Feltro -->
            <div
                class="felt relative mt-2 grid min-h-[19rem] flex-1 grid-cols-[auto_1fr_auto] grid-rows-[auto_1fr_auto] gap-1 rounded-3xl p-2 shadow-inner ring-4 ring-amber-900/60 sm:mt-3 sm:min-h-[22rem] sm:gap-2 sm:p-3"
            >
                <!-- Jogadores à volta -->
                <div
                    v-for="pos in ['top', 'left', 'right']"
                    :key="pos"
                    :class="[
                        'flex flex-col items-center justify-center',
                        pos === 'top' ? 'col-start-2 row-start-1' : pos === 'left' ? 'col-start-1 row-start-2' : 'col-start-3 row-start-2',
                    ]"
                >
                    <div class="relative flex flex-col items-center gap-1">
                        <transition name="bubble">
                            <div
                                v-if="bubbles[seatAt(pos)]"
                                :key="bubbles[seatAt(pos)].id"
                                :class="[
                                    'bubble absolute z-30 w-max rounded-2xl px-3 py-1 text-sm font-semibold text-slate-900 shadow-lg',
                                    bubbles[seatAt(pos)].kind === 'bot' ? 'max-w-48 bg-amber-50 ring-2 ring-amber-400' : 'max-w-40 bg-white',
                                    pos === 'top' ? 'top-full mt-1' : 'bottom-full mb-1',
                                    pos === 'left' ? 'left-0' : pos === 'right' ? 'right-0' : '',
                                ]"
                            >
                                <span
                                    :class="
                                        bubbles[seatAt(pos)].kind === 'emoji'
                                            ? 'text-3xl leading-none'
                                            : bubbles[seatAt(pos)].kind === 'bot'
                                              ? 'line-clamp-3'
                                              : 'line-clamp-2'
                                    "
                                >{{ bubbles[seatAt(pos)].body }}</span>
                            </div>
                        </transition>
                        <p
                            :class="[
                                'max-w-20 truncate rounded-full px-2 py-0.5 text-[11px] font-semibold sm:max-w-24 sm:text-xs',
                                game.actingSeats.includes(seatAt(pos)) ? 'bg-amber-400 text-amber-950 animate-pulse' : 'bg-black/30',
                            ]"
                        >
                            {{ seatLabel(seatAt(pos)) }}
                        </p>
                        <TransitionGroup
                            tag="div"
                            name="deal"
                            :class="[
                                'flex',
                                pos === 'top'
                                    ? game.partnerCards
                                        ? 'gap-1 sm:gap-1.5' // mão de onze: cartas do parceiro lado a lado, todas legíveis
                                        : '-space-x-6'
                                    : '-space-y-10 flex-col sm:flex-row sm:-space-x-6 sm:space-y-0',
                            ]"
                        >
                            <template v-if="pos === 'top' && game.partnerCards">
                                <PlayingCard
                                    v-for="(c, i) in game.partnerCards"
                                    :key="`${game.handNumber}-${c}`"
                                    :code="c"
                                    :manilha="game.manilha"
                                    size="sm"
                                    :style="{ '--deal-delay': `${i * 90}ms` }"
                                />
                            </template>
                            <template v-else>
                                <PlayingCard
                                    v-for="n in game.cardCounts[seatAt(pos)]"
                                    :key="`${game.handNumber}-${n}`"
                                    size="sm"
                                    :style="{ '--deal-delay': `${(n - 1) * 90}ms` }"
                                />
                            </template>
                        </TransitionGroup>
                    </div>
                </div>

                <!-- Centro: vira e cartas jogadas -->
                <div class="col-start-2 row-start-2 grid grid-cols-3 grid-rows-3 place-items-center gap-0.5">
                    <div
                        v-for="spot in [
                            { pos: 'top', cls: 'col-start-2 row-start-1' },
                            { pos: 'left', cls: 'col-start-1 row-start-2' },
                            { pos: 'right', cls: 'col-start-3 row-start-2' },
                            { pos: 'bottom', cls: 'col-start-2 row-start-3' },
                        ]"
                        :key="spot.pos"
                        :class="[spot.cls, 'grid transition-opacity duration-300', showingLastRound && !tablePlays[spot.pos]?.winner ? 'opacity-50' : '']"
                    >
                        <Transition
                            :enter-from-class="enterClass(spot.pos)"
                            enter-active-class="card-move"
                            leave-active-class="card-move"
                            :leave-to-class="leaveClass()"
                        >
                            <div
                                v-if="tablePlays[spot.pos]"
                                :key="tablePlays[spot.pos].card ?? `coberta-${spot.pos}`"
                                :class="[
                                    'relative col-start-1 row-start-1 rounded-lg',
                                    tablePlays[spot.pos].winner ? 'winner-card ring-4 ring-amber-300' : '',
                                ]"
                            >
                                <PlayingCard :code="tablePlays[spot.pos].card" :manilha="game.manilha" />
                                <span
                                    v-if="tablePlays[spot.pos].covered"
                                    class="absolute -bottom-2 left-1/2 -translate-x-1/2 rounded-full bg-black/70 px-1.5 text-[9px] font-bold uppercase"
                                    >coberta</span
                                >
                            </div>
                        </Transition>
                    </div>
                    <div class="col-start-2 row-start-2 flex flex-col items-center">
                        <Transition name="vira" mode="out-in">
                            <PlayingCard :key="`${game.handNumber}-${game.vira}`" :code="game.vira" size="sm" />
                        </Transition>
                        <p class="mt-1 text-center text-[10px] uppercase leading-tight tracking-wide text-emerald-100/80">
                            vira<span class="hidden sm:inline"> · </span><br class="sm:hidden" />manilha {{ game.manilha }}
                        </p>
                    </div>
                </div>

                <div class="relative col-span-3 row-start-3 flex justify-center">
                    <transition name="bubble">
                        <div
                            v-if="bubbles[mySeat]"
                            :key="bubbles[mySeat].id"
                            class="bubble absolute bottom-full z-30 mb-1 w-max max-w-48 rounded-2xl bg-amber-100 px-3 py-1 text-sm font-semibold text-slate-900 shadow-lg"
                        >
                            <span :class="bubbles[mySeat].kind === 'emoji' ? 'text-3xl leading-none' : 'line-clamp-2'">{{ bubbles[mySeat].body }}</span>
                        </div>
                    </transition>
                    <p
                        :class="[
                            'inline-block rounded-full px-3 py-0.5 text-xs font-semibold',
                            game.actingSeats.includes(mySeat) ? 'bg-amber-400 text-amber-950' : 'bg-black/30',
                        ]"
                    >
                        {{ playerName(mySeat) }} (tu)
                    </p>
                </div>

                <!-- Grito de truco, seis, nove, doze (ou "aceite") -->
                <transition name="raise">
                    <div v-if="raiseBanner" :key="raiseBanner.key" class="pointer-events-none absolute inset-0 z-40 flex items-center justify-center">
                        <div :class="['raise-banner rounded-2xl px-6 py-3 text-center text-white shadow-2xl ring-4 ring-white/80', raiseColors[raiseBanner.level]]">
                            <p v-if="raiseBanner.who" class="text-sm font-semibold opacity-90">{{ raiseBanner.who }} {{ raiseBanner.who === 'Tu' ? 'pediste' : 'pediu' }}</p>
                            <p :class="['font-black tracking-wider', raiseBanner.level ? 'text-4xl sm:text-6xl' : 'text-2xl sm:text-3xl']">{{ raiseBanner.call }}</p>
                        </div>
                    </div>
                </transition>

                <transition name="fade">
                    <div
                        v-if="lastRoundText && !toast"
                        class="absolute inset-x-0 bottom-12 z-10 mx-auto w-fit rounded-full bg-black/80 px-4 py-1 text-sm font-bold text-amber-200 shadow-lg"
                    >
                        {{ lastRoundText }}
                    </div>
                </transition>

                <transition name="fade">
                    <div v-if="toast" class="absolute inset-x-4 top-1/3 z-20 mx-auto w-fit rounded-xl bg-black/80 px-5 py-3 text-center font-bold shadow-2xl">
                        {{ toast }}
                    </div>
                </transition>
            </div>

            <!-- Reações rápidas e conversa -->
            <div class="mt-2 flex items-center gap-1.5">
                <div class="flex flex-1 gap-1 overflow-x-auto">
                    <button
                        v-for="e in emojis"
                        :key="e"
                        class="shrink-0 rounded-full bg-black/25 px-1.5 py-0.5 text-lg transition sm:px-2 sm:text-xl hover:scale-125 hover:bg-black/40 disabled:opacity-50"
                        :disabled="chatSending"
                        :aria-label="`Reagir com ${e}`"
                        @click="sendChat('emoji', e)"
                    >
                        {{ e }}
                    </button>
                </div>
                <button class="relative shrink-0 rounded-full bg-emerald-900 px-3 py-1 text-sm font-semibold ring-1 ring-emerald-700 hover:bg-emerald-800" @click="openChat">
                    💬 <span class="hidden sm:inline">Conversa</span>
                    <span v-if="unread" class="absolute -top-1.5 -right-1.5 min-w-5 rounded-full bg-red-500 px-1 text-center text-[11px] font-bold leading-5">{{ unread }}</span>
                </button>
            </div>
            <p v-if="chatError && !chatOpen" class="mt-1 text-center text-xs text-red-300">{{ chatError }}</p>

            <!-- Pedidos de truco e mão de onze -->
            <div
                v-if="actions.includes('accept')"
                :key="`pedido-${game.pending?.to}`"
                class="shake mt-2 flex flex-wrap items-center justify-center gap-2 rounded-xl bg-red-900/70 p-3 ring-2 ring-red-500"
            >
                <p class="w-full text-center text-lg font-black">{{ playerName(game.pending.seat) }} pediu {{ raiseLabel(game.nextRaise) }}</p>
                <button class="rounded-lg bg-emerald-500 px-4 py-2 font-bold text-emerald-950" :disabled="busy" @click="act('accept')">Aceitar</button>
                <button class="rounded-lg bg-slate-200 px-4 py-2 font-bold text-slate-900" :disabled="busy" @click="act('run')">Correr</button>
                <button v-if="actions.includes('raise')" class="truco-btn rounded-lg bg-amber-400 px-4 py-2 font-black text-amber-950" :disabled="busy" @click="act('raise')">
                    {{ raiseLabel(game.counterRaise) }}
                </button>
            </div>

            <div v-else-if="actions.includes('eleven_play')" class="mt-2 flex flex-wrap items-center justify-center gap-2 rounded-xl bg-amber-900/60 p-3 ring-1 ring-amber-500">
                <p class="w-full text-center text-sm">Mão de onze: vês as cartas do parceiro. Jogar vale 3 pontos; correr dá 1 ponto a eles.</p>
                <button class="rounded-lg bg-emerald-500 px-4 py-2 font-bold text-emerald-950" :disabled="busy" @click="act('eleven_play')">Jogar</button>
                <button class="rounded-lg bg-slate-200 px-4 py-2 font-bold text-slate-900" :disabled="busy" @click="act('eleven_run')">Correr</button>
            </div>

            <!-- A minha mão -->
            <div
                :class="[
                    'relative mt-2 rounded-2xl px-2 pb-2 pt-3 transition-colors duration-300',
                    actions.includes('play') ? 'bg-amber-400/10 ring-2 ring-amber-400/70' : 'ring-2 ring-transparent',
                ]"
            >
                <transition name="fade">
                    <p
                        v-if="actions.includes('play')"
                        class="turn-pill absolute -top-3 left-1/2 z-10 -translate-x-1/2 whitespace-nowrap rounded-full bg-amber-400 px-3 py-0.5 text-xs font-black uppercase tracking-wide text-amber-950 shadow"
                    >
                        É a tua vez!
                    </p>
                </transition>

                <div class="flex items-center justify-center gap-2 sm:gap-4">
                    <TransitionGroup tag="div" name="deal" class="flex items-end gap-2 sm:gap-3">
                        <PlayingCard
                            v-for="(c, i) in game.myCards"
                            :key="`${game.handNumber}-${c}`"
                            :code="c"
                            :manilha="game.manilha"
                            size="lg"
                            :clickable="actions.includes('play') && !busy"
                            :class="coverMode ? 'opacity-70 ring-2 ring-sky-300' : ''"
                            :style="{ '--deal-delay': `${i * 120}ms` }"
                            @pick="playCard"
                        />
                    </TransitionGroup>
                    <div v-if="actions.includes('truco') || actions.includes('cover')" class="flex flex-col items-stretch gap-2">
                        <button
                            v-if="actions.includes('cover')"
                            :class="[
                                'rounded-full px-3 py-2 text-xs font-bold shadow sm:px-4 sm:text-sm',
                                coverMode ? 'bg-sky-300 text-sky-950' : 'bg-black/30 ring-1 ring-sky-300/60 hover:bg-black/50',
                            ]"
                            :disabled="busy"
                            :title="'Escolhe uma carta para a jogar virada para baixo (perde para qualquer carta)'"
                            @click="coverMode = !coverMode"
                        >
                            {{ coverMode ? 'Escolhe a carta…' : 'Jogar coberta' }}
                        </button>
                        <button
                            v-if="actions.includes('truco')"
                            class="truco-btn rounded-full bg-red-600 px-4 py-2 text-base font-black sm:px-5 sm:text-lg tracking-wide text-white shadow-lg hover:bg-red-500"
                            :disabled="busy"
                            @click="act('truco')"
                        >
                            {{ raiseLabel(game.nextRaise) }}
                        </button>
                    </div>

                </div>
            </div>

            <div v-if="game.status === 'finished'" class="mt-3 text-center">
                <p class="text-lg font-bold">{{ statusText }} {{ game.score[myTeam] }} a {{ game.score[1 - myTeam] }}</p>
                <p v-if="myRatingChange !== null" :class="['text-sm font-bold', myRatingChange >= 0 ? 'text-emerald-300' : 'text-red-300']">
                    {{ myRatingChange >= 0 ? '+' : '' }}{{ myRatingChange }} pontos no ranking
                </p>
                <p v-else-if="seated && !page.props.auth?.user" class="text-sm text-emerald-200/80">
                    <a href="/criar-conta" class="text-amber-300 underline">Cria uma conta</a> para as próximas partidas contarem para o ranking e guardares o teu nível.
                </p>
                <div v-if="myProgress" class="mx-auto mt-2 max-w-sm rounded-xl bg-black/30 p-3 text-sm ring-1 ring-amber-400/40">
                    <p class="text-lg font-black text-amber-300">+{{ myProgress.xp }} XP</p>
                    <p v-if="myProgress.reduced" class="text-xs text-emerald-200/70">XP reduzido: muitas partidas só contra bots hoje ou bots fáceis.</p>
                    <p v-if="myProgress.levelUp" class="mt-1 font-bold text-amber-200">
                        ⬆️ Subiste ao nível {{ myProgress.level.level }} · {{ myProgress.level.title }}!
                    </p>
                    <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-emerald-950">
                        <div class="h-full bg-amber-400" :style="{ width: `${myProgress.level.percent}%` }"></div>
                    </div>
                    <p class="mt-1 text-xs text-emerald-200/70">
                        Nível {{ myProgress.level.level }} · {{ myProgress.level.current }}/{{ myProgress.level.needed }} XP
                    </p>
                    <p v-for="(m, i) in myProgress.missions" :key="`m${i}`" class="mt-1 text-emerald-100">✅ Missão: {{ m.text }} (+{{ m.xp }} XP)</p>
                    <p v-for="a in myProgress.achievements" :key="a.key" class="mt-1 text-emerald-100" :title="a.description">
                        {{ a.icon }} Conquista nova: <b>{{ a.name }}</b>
                    </p>
                </div>
                <div class="mt-2 flex flex-wrap justify-center gap-2">
                    <button v-if="state.isHost" class="rounded-lg bg-amber-400 px-6 py-2 font-bold text-amber-950" @click="start">Jogar outra</button>
                    <!-- Partidas da fila: voltar a procurar com outras pessoas -->
                    <button
                        v-if="seated && state.origin === 'fila'"
                        class="rounded-lg bg-emerald-700 px-6 py-2 font-bold text-white ring-1 ring-emerald-500"
                        @click="router.post('/fila')"
                    >
                        Procurar nova partida
                    </button>
                </div>
            </div>
        </section>

        <!-- Conversa: painel de baixo no telemóvel, lateral no computador -->
        <transition name="sheet">
            <div v-if="chatOpen && seated" class="fixed inset-0 z-50 flex items-end justify-end bg-black/40 sm:items-stretch" @click.self="chatOpen = false">
                <div class="h-[70dvh] w-full rounded-t-2xl bg-emerald-900 shadow-2xl ring-1 ring-emerald-700 sm:h-full sm:w-96 sm:rounded-none">
                    <TableChat :messages="chat" :my-seat="mySeat" :sending="chatSending" :error="chatError" @send="sendChat" @close="chatOpen = false" />
                </div>
            </div>
        </transition>
    </main>
</template>

<style scoped>
.fade-enter-active,
.fade-leave-active {
    transition: opacity 0.3s;
}
.fade-enter-from,
.fade-leave-to {
    opacity: 0;
}

/* Cartas a chegar à mão (dar) e a sair dela (jogar). */
.deal-enter-active {
    transition:
        transform 0.45s cubic-bezier(0.2, 0.8, 0.3, 1.2),
        opacity 0.3s;
    transition-delay: var(--deal-delay, 0ms);
}
.deal-enter-from {
    opacity: 0;
    transform: translateY(-9rem) rotate(-12deg) scale(0.5);
}
.deal-leave-active {
    transition:
        transform 0.2s ease-in,
        opacity 0.2s;
}
.deal-leave-to {
    opacity: 0;
    transform: translateY(-3rem) scale(0.8);
}

/* Carta jogada: entra na mesa vinda do lado de quem a jogou. */
.card-move {
    transition:
        transform 0.35s cubic-bezier(0.2, 0.8, 0.3, 1.1),
        opacity 0.35s;
}
.from-bottom {
    opacity: 0;
    transform: translateY(6rem) scale(1.2);
}
.from-top {
    opacity: 0;
    transform: translateY(-5rem) scale(0.8);
}
.from-left {
    opacity: 0;
    transform: translateX(-5rem) rotate(-20deg);
}
.from-right {
    opacity: 0;
    transform: translateX(5rem) rotate(20deg);
}
.card-out {
    opacity: 0;
}

/* Recolher a vaza: as cartas vão para quem a ganhou. */
.collect-bottom {
    opacity: 0;
    transform: translateY(9rem) scale(0.5);
}
.collect-top {
    opacity: 0;
    transform: translateY(-9rem) scale(0.5);
}
.collect-left {
    opacity: 0;
    transform: translateX(-9rem) scale(0.5);
}
.collect-right {
    opacity: 0;
    transform: translateX(9rem) scale(0.5);
}
.collect-center {
    opacity: 0;
    transform: scale(0.3);
}

.winner-card {
    animation: winner 0.6s ease-out;
}
@keyframes winner {
    40% {
        transform: scale(1.15);
    }
}

/* Vira nova a cada mão. */
.vira-enter-active,
.vira-leave-active {
    transition:
        transform 0.3s,
        opacity 0.3s;
}
.vira-enter-from,
.vira-leave-to {
    opacity: 0;
    transform: rotateY(90deg);
}

/* Grito de truco. */
.raise-enter-active {
    animation: raise-in 0.45s cubic-bezier(0.2, 0.8, 0.3, 1.4);
}
.raise-leave-active {
    transition: opacity 0.3s;
}
.raise-leave-to {
    opacity: 0;
}
@keyframes raise-in {
    from {
        opacity: 0;
        transform: scale(0.2) rotate(-8deg);
    }
}
.raise-banner {
    animation: wobble 0.5s 0.4s ease-in-out;
}
@keyframes wobble {
    25% {
        transform: rotate(-4deg) scale(1.05);
    }
    75% {
        transform: rotate(4deg) scale(1.05);
    }
}

/* Botão de truco a chamar a atenção. */
.truco-btn {
    animation: glow 1.6s ease-in-out infinite;
}
@keyframes glow {
    50% {
        box-shadow: 0 0 0 6px rgb(248 113 113 / 0.35);
    }
}

/* Painel de resposta a truco treme quando aparece. */
.shake {
    animation: shake 0.45s;
}
@keyframes shake {
    20%,
    60% {
        transform: translateX(-6px);
    }
    40%,
    80% {
        transform: translateX(6px);
    }
}

.turn-pill {
    animation: bounce-in 0.5s cubic-bezier(0.2, 0.8, 0.3, 1.5);
}
@keyframes bounce-in {
    from {
        transform: translate(-50%, 0.75rem) scale(0.6);
        opacity: 0;
    }
}

.value-pop {
    animation: bounce-in-plain 0.5s;
}
@keyframes bounce-in-plain {
    40% {
        transform: scale(1.6);
    }
}

/* Balões de conversa junto aos jogadores. */
.bubble-enter-active {
    animation: bubble-in 0.3s cubic-bezier(0.2, 0.8, 0.3, 1.4);
}
.bubble-leave-active {
    transition: opacity 0.3s;
}
.bubble-leave-to {
    opacity: 0;
}
@keyframes bubble-in {
    from {
        opacity: 0;
        transform: scale(0.5);
    }
}

/* Painel da conversa. */
.sheet-enter-active,
.sheet-leave-active {
    transition: opacity 0.25s;
}
.sheet-enter-from,
.sheet-leave-to {
    opacity: 0;
}

@media (prefers-reduced-motion: reduce) {
    *,
    *::before,
    *::after {
        animation: none !important;
        transition-duration: 0.01ms !important;
        transition-delay: 0ms !important;
    }
}
</style>
