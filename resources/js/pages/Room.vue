<script setup>
import { computed, onMounted, onBeforeUnmount, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import PlayingCard from '../components/PlayingCard.vue';

const props = defineProps({ initialState: { type: Object, required: true } });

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
const myTeam = computed(() => (seated.value ? mySeat.value % 2 : 0));
const shareUrl = computed(() => window.location.origin + `/s/${state.value.code}`);
const actions = computed(() => game.value?.actions ?? []);

// ------------------------------------------------------------------
// Sincronização com o servidor
// ------------------------------------------------------------------

async function refresh() {
    const response = await fetch(`/s/${state.value.code}/estado`, { headers: { Accept: 'application/json' } });
    if (!response.ok) return;
    const data = await response.json();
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
    }
    // Rede de segurança caso o WebSocket caia.
    poll = setInterval(refresh, window.Echo ? 8000 : 2000);
});

onBeforeUnmount(() => {
    clearInterval(poll);
    window.Echo?.leave(`room.${state.value.code}`);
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
    },
);
</script>

<template>
    <Head :title="`Sala ${state.code}`" />

    <main class="mx-auto flex min-h-screen max-w-3xl flex-col px-4 py-4">
        <header class="flex items-center justify-between gap-2">
            <a href="/" class="text-lg font-black text-amber-300">🃏 Truco</a>
            <div class="flex items-center gap-2">
                <button class="rounded-full bg-emerald-900 px-3 py-1 text-xs ring-1 ring-emerald-700 hover:bg-emerald-800" @click="copyLink">
                    {{ copied ? 'Link copiado!' : `Sala ${state.code} · copiar link` }}
                </button>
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
                <input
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
        </section>

        <!-- Mesa de jogo -->
        <section v-else class="mt-3 flex flex-1 flex-col">
            <!-- Placar -->
            <div class="flex items-center justify-between rounded-xl bg-emerald-900/70 px-4 py-2 ring-1 ring-emerald-700">
                <div class="text-center">
                    <p class="text-xs text-emerald-200/70">Nós</p>
                    <p class="text-2xl font-black text-amber-300">{{ game.score[myTeam] }}</p>
                </div>
                <div class="text-center text-sm">
                    <p class="font-semibold">{{ statusText }}</p>
                    <p class="text-xs text-emerald-200/70">
                        Mão vale {{ game.value }} · <span v-if="game.iron">mão de ferro · </span>
                        <span class="inline-flex gap-1 align-middle">
                            <span v-for="(mark, i) in roundMarks" :key="i" :class="['inline-block h-2.5 w-2.5 rounded-full', mark]"></span>
                        </span>
                    </p>
                </div>
                <div class="text-center">
                    <p class="text-xs text-emerald-200/70">Eles</p>
                    <p class="text-2xl font-black text-red-300">{{ game.score[1 - myTeam] }}</p>
                </div>
            </div>

            <!-- Feltro -->
            <div class="felt relative mt-3 grid flex-1 grid-cols-[auto_1fr_auto] grid-rows-[auto_1fr_auto] gap-2 rounded-3xl p-3 shadow-inner ring-4 ring-amber-900/60" style="min-height: 22rem">
                <!-- Jogadores à volta -->
                <div
                    v-for="pos in ['top', 'left', 'right']"
                    :key="pos"
                    :class="[
                        'flex flex-col items-center justify-center gap-1',
                        pos === 'top' ? 'col-start-2 row-start-1' : pos === 'left' ? 'col-start-1 row-start-2' : 'col-start-3 row-start-2',
                    ]"
                >
                    <p
                        :class="[
                            'max-w-24 truncate rounded-full px-2 py-0.5 text-xs font-semibold',
                            game.actingSeats.includes(seatAt(pos)) ? 'bg-amber-400 text-amber-950 animate-pulse' : 'bg-black/30',
                        ]"
                    >
                        {{ seatLabel(seatAt(pos)) }}
                    </p>
                    <div class="flex -space-x-6">
                        <template v-if="pos === 'top' && game.partnerCards">
                            <PlayingCard v-for="c in game.partnerCards" :key="c" :code="c" :manilha="game.manilha" size="sm" />
                        </template>
                        <template v-else>
                            <PlayingCard v-for="n in game.cardCounts[seatAt(pos)]" :key="n" size="sm" />
                        </template>
                    </div>
                </div>

                <!-- Centro: vira e cartas jogadas -->
                <div class="col-start-2 row-start-2 grid grid-cols-3 grid-rows-3 place-items-center">
                    <div
                        v-for="spot in [
                            { pos: 'top', cls: 'col-start-2 row-start-1' },
                            { pos: 'left', cls: 'col-start-1 row-start-2' },
                            { pos: 'right', cls: 'col-start-3 row-start-2' },
                            { pos: 'bottom', cls: 'col-start-2 row-start-3' },
                        ]"
                        :key="spot.pos"
                        :class="[spot.cls, 'transition', showingLastRound && !tablePlays[spot.pos]?.winner ? 'opacity-50' : '']"
                    >
                        <div v-if="tablePlays[spot.pos]" :class="['relative rounded-lg', tablePlays[spot.pos].winner ? 'ring-4 ring-amber-300' : '']">
                            <PlayingCard :code="tablePlays[spot.pos].card" :manilha="game.manilha" />
                            <span
                                v-if="tablePlays[spot.pos].covered"
                                class="absolute -bottom-2 left-1/2 -translate-x-1/2 rounded-full bg-black/70 px-1.5 text-[9px] font-bold uppercase"
                            >coberta</span>
                        </div>
                    </div>
                    <div class="col-start-2 row-start-2 flex flex-col items-center">
                        <PlayingCard :code="game.vira" size="sm" />
                        <p class="mt-1 text-[10px] uppercase tracking-wide text-emerald-100/80">vira · manilha {{ game.manilha }}</p>
                    </div>
                </div>

                <div class="col-span-3 row-start-3 text-center">
                    <p
                        :class="[
                            'inline-block rounded-full px-3 py-0.5 text-xs font-semibold',
                            game.actingSeats.includes(mySeat) ? 'bg-amber-400 text-amber-950' : 'bg-black/30',
                        ]"
                    >
                        {{ playerName(mySeat) }} (tu)
                    </p>
                </div>

                <transition name="fade">
                    <div
                        v-if="lastRoundText && !toast"
                        class="absolute inset-x-0 bottom-12 z-10 mx-auto w-fit rounded-full bg-black/80 px-4 py-1 text-sm font-bold text-amber-200 shadow-lg"
                    >
                        {{ lastRoundText }}
                    </div>
                </transition>

                <transition name="fade">
                    <div v-if="toast" class="absolute inset-x-0 top-1/3 mx-auto w-fit rounded-xl bg-black/80 px-5 py-3 text-center font-bold shadow-2xl">
                        {{ toast }}
                    </div>
                </transition>
            </div>

            <!-- Pedidos de truco e mão de onze -->
            <div v-if="actions.includes('accept')" class="mt-3 flex flex-wrap items-center justify-center gap-2 rounded-xl bg-red-900/60 p-3 ring-1 ring-red-500">
                <p class="w-full text-center font-bold">{{ playerName(game.pending.seat) }} pediu {{ raiseLabel(game.nextRaise) }}</p>
                <button class="rounded-lg bg-emerald-500 px-4 py-2 font-bold text-emerald-950" :disabled="busy" @click="act('accept')">Aceitar</button>
                <button class="rounded-lg bg-slate-200 px-4 py-2 font-bold text-slate-900" :disabled="busy" @click="act('run')">Correr</button>
                <button v-if="actions.includes('raise')" class="rounded-lg bg-amber-400 px-4 py-2 font-bold text-amber-950" :disabled="busy" @click="act('raise')">
                    {{ raiseLabel(game.counterRaise) }}
                </button>
            </div>

            <div v-else-if="actions.includes('eleven_play')" class="mt-3 flex flex-wrap items-center justify-center gap-2 rounded-xl bg-amber-900/60 p-3 ring-1 ring-amber-500">
                <p class="w-full text-center text-sm">Mão de onze: vês as cartas do parceiro. Jogar vale 3 pontos; correr dá 1 ponto a eles.</p>
                <button class="rounded-lg bg-emerald-500 px-4 py-2 font-bold text-emerald-950" :disabled="busy" @click="act('eleven_play')">Jogar</button>
                <button class="rounded-lg bg-slate-200 px-4 py-2 font-bold text-slate-900" :disabled="busy" @click="act('eleven_run')">Correr</button>
            </div>

            <!-- A minha mão -->
            <div class="mt-3 flex items-end justify-center gap-3 pb-2">
                <PlayingCard
                    v-for="c in game.myCards"
                    :key="c"
                    :code="c"
                    :manilha="game.manilha"
                    size="lg"
                    :clickable="actions.includes('play') && !busy"
                    :class="coverMode ? 'opacity-70 ring-2 ring-sky-300' : ''"
                    @pick="playCard"
                />
                <button
                    v-if="actions.includes('cover')"
                    :class="[
                        'ml-2 self-center rounded-full px-4 py-2 text-sm font-bold shadow',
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
                    class="ml-2 self-center rounded-full bg-red-600 px-5 py-3 text-lg font-black tracking-wide text-white shadow-lg hover:bg-red-500"
                    :disabled="busy"
                    @click="act('truco')"
                >
                    {{ raiseLabel(game.nextRaise) }}
                </button>
            </div>

            <div v-if="game.status === 'finished'" class="mt-3 text-center">
                <p class="text-lg font-bold">{{ statusText }} {{ game.score[myTeam] }} a {{ game.score[1 - myTeam] }}</p>
                <button v-if="state.isHost" class="mt-2 rounded-lg bg-amber-400 px-6 py-2 font-bold text-amber-950" @click="start">Jogar outra</button>
            </div>
        </section>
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
</style>
