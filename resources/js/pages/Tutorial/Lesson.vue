<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import PlayingCard from '../../components/PlayingCard.vue';
import { useSounds } from '../../composables/useSounds';

// Lição do tutorial. Tudo o que acontece vem do servidor (guião + motor do
// jogo); aqui só se mostra a mesa e o texto do treinador.

const props = defineProps({
    initialState: { type: Object, required: true },
});

const page = usePage();
const { muted, play, toggleMute } = useSounds();

const state = ref(props.initialState);
const error = ref(null);
const busy = ref(false);
const coverMode = ref(false);
const achievement = ref(null);

const game = computed(() => state.value.game);
const step = computed(() => state.value.step);
const lesson = computed(() => state.value.lesson);
const waiting = computed(() => step.value.waiting);
const mark = computed(() => step.value.mark);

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

async function send(path, body = {}) {
    if (busy.value) return;
    busy.value = true;
    error.value = null;
    try {
        const { response, data } = await post(`/aprender/${lesson.value.number}/${path}`, body);
        if (!response.ok) {
            error.value = data.message ?? 'Não foi possível continuar.';
            return;
        }
        state.value = data;
        if (data.achievement) achievement.value = data.achievement;
    } catch {
        error.value = 'Sem ligação ao servidor. Tenta outra vez.';
    } finally {
        busy.value = false;
    }
}

const advance = () => send('avancar');
const act = (action, card = null) => send('jogada', { action, card });
const restart = () => send('recomecar');

function playCard(card) {
    act(coverMode.value ? 'cover' : 'play', card);
    coverMode.value = false;
}

// Jogadas dos bots: avançam sozinhas, com uma pausa para se verem.
let autoTimer = null;
watch(
    () => [waiting.value, step.value.index, game.value.table.length],
    () => {
        clearTimeout(autoTimer);
        if (waiting.value !== 'auto') return;
        // Depois de fechar uma vaza espera-se mais, para ver quem a ganhou.
        const roundJustClosed = game.value.table.length === 0 && game.value.rounds.length > 0;
        autoTimer = setTimeout(() => {
            if (!busy.value) advance();
            else autoTimer = setTimeout(advance, 400);
        }, roundJustClosed ? 1600 : 900);
    },
    { immediate: true },
);
onBeforeUnmount(() => clearTimeout(autoTimer));

// ------------------------------------------------------------------
// Mesa
// ------------------------------------------------------------------

// Eu em baixo (lugar 0), Rita à direita (1), Zé em cima (2), Tó à esquerda (3).
const POS = ['bottom', 'right', 'top', 'left'];
const seatAt = (pos) => POS.indexOf(pos);
const name = (seat) => state.value.seats[seat];

// Enquanto ninguém joga a carta seguinte, a vaza fechada fica na mesa com a vencedora destacada.
const showingLastRound = computed(() => game.value.table.length === 0 && game.value.lastRound !== null);

const tablePlays = computed(() => {
    const plays = {};
    const source = showingLastRound.value ? game.value.lastRound.plays : game.value.table;
    for (const p of source) {
        plays[POS[p.seat]] = {
            card: p.covered && p.seat !== 0 ? null : p.card,
            covered: p.covered,
            winner: showingLastRound.value && p.seat === game.value.lastRound.winnerSeat,
        };
    }
    return plays;
});

const roundMarks = computed(() =>
    [0, 1, 2].map((i) => {
        const r = game.value.rounds[i];
        if (!r) return 'bg-emerald-950/60';
        if (r.winnerTeam === null) return 'bg-slate-300';
        return r.winnerTeam === 0 ? 'bg-amber-400' : 'bg-red-500';
    }),
);

const raiseLabel = (n) => (n ? n.toUpperCase() + '!' : '');

const statusText = computed(() => {
    const g = game.value;
    if (g.status === 'finished') return g.winnerTeam === 0 ? 'Vitória! 🎉' : 'Derrota.';
    if (g.ended) {
        const last = g.lastHand;
        if (last.winnerTeam === null) return 'Mão empatada';
        return last.winnerTeam === 0 ? `Ganhámos ${last.points} ponto${last.points > 1 ? 's' : ''}` : `Eles ganharam ${last.points} ponto${last.points > 1 ? 's' : ''}`;
    }
    if (g.eleven && !g.eleven.decided) return 'Mão de onze';
    if (g.pending) return `${name(g.pending.seat)} pediu ${g.nextRaise?.toUpperCase()}!`;
    if (g.turn === 0) return 'É a tua vez';
    return `Vez de ${name(g.turn)}`;
});

// Destaque da parte da mesa de que o treinador está a falar.
const spot = (what) => (mark.value === what ? 'tutorial-spot' : '');

// Sons: carta na mesa, pedidos e fim da mão.
watch(
    () => game.value.table.length,
    (n, old) => {
        if (n > old) play('card');
    },
);
watch(
    () => game.value.pending?.to,
    (to) => {
        if (to) play('truco', { 3: 1, 6: 2, 9: 3, 12: 4 }[to] ?? 1);
    },
);
watch(
    () => game.value.ended,
    (ended) => {
        if (ended) play(game.value.lastHand.winnerTeam === 0 ? 'handWon' : 'handLost');
    },
);

// Qual a ação que o guião pede (para destacar o botão certo).
const expected = computed(() => (waiting.value === 'action' ? step.value.action : null));
const canPlayCards = computed(() => ['play', 'cover'].includes(expected.value) && !busy.value);
const isLast = computed(() => lesson.value.next === null);
const progress = computed(() => Math.round((100 * step.value.index) / step.value.total));

// No fim do tutorial: mesa a sério contra bots fáceis.
function playForReal() {
    const playerName = page.props.auth?.user?.name ?? page.props.playerName;
    if (!playerName) return router.visit('/');
    router.post('/salas', { name: playerName, bot_level: 'facil', bot_talk: true, private: true });
}
</script>

<template>
    <Head :title="`Tutorial · ${lesson.title}`" />

    <main class="mx-auto flex min-h-dvh max-w-3xl flex-col px-2 py-2 sm:px-4 sm:py-4">
        <header class="flex items-center justify-between gap-2 px-1">
            <Link href="/aprender" class="text-sm font-bold text-amber-300">← Lições</Link>
            <p class="truncate text-sm font-bold">
                {{ lesson.icon }} Lição {{ lesson.number }} de {{ lesson.total }} · {{ lesson.title }}
            </p>
            <div class="flex items-center gap-1.5">
                <button
                    class="rounded-full bg-black/30 px-2.5 py-1 text-sm ring-1 ring-emerald-700 hover:bg-black/50"
                    :aria-label="muted ? 'Ligar o som' : 'Desligar o som'"
                    @click="toggleMute"
                >
                    {{ muted ? '🔇' : '🔊' }}
                </button>
                <button
                    class="rounded-full bg-black/30 px-3 py-1 text-xs ring-1 ring-emerald-700 hover:bg-black/50"
                    :disabled="busy"
                    title="Começar esta lição do início"
                    @click="restart"
                >
                    ↺ <span class="hidden sm:inline">Recomeçar</span>
                </button>
            </div>
        </header>

        <div class="mx-1 mt-2 h-1 overflow-hidden rounded-full bg-emerald-950">
            <div class="h-full bg-amber-400 transition-all duration-500" :style="{ width: `${progress}%` }"></div>
        </div>

        <!-- Placar -->
        <div class="mt-2 flex items-center justify-between rounded-xl bg-emerald-900/70 px-3 py-1.5 ring-1 ring-emerald-700 sm:px-4 sm:py-2">
            <div :class="['rounded-lg px-2 text-center', spot('score')]">
                <p class="text-xs text-emerald-200/70">Nós</p>
                <p class="text-2xl font-black text-amber-300">{{ game.score[0] }}</p>
            </div>
            <div class="text-center text-sm">
                <p class="font-semibold">{{ statusText }}</p>
                <p class="text-xs text-emerald-200/70">
                    <span :class="['rounded px-1', spot('value')]">Mão vale <b class="text-white">{{ game.value }}</b></span> ·
                    <span :class="['inline-flex gap-1 rounded px-1 align-middle', spot('rounds')]" title="Vazas: amarelo nossa, vermelho deles, branco empate">
                        <span v-for="(m, i) in roundMarks" :key="i" :class="['inline-block h-2.5 w-2.5 rounded-full transition-colors duration-500', m]"></span>
                    </span>
                </p>
            </div>
            <div :class="['rounded-lg px-2 text-center', spot('score')]">
                <p class="text-xs text-emerald-200/70">Eles</p>
                <p class="text-2xl font-black text-red-300">{{ game.score[1] }}</p>
            </div>
        </div>

        <!-- Feltro -->
        <div
            class="felt relative mt-2 grid min-h-[17rem] flex-1 grid-cols-[auto_1fr_auto] grid-rows-[auto_1fr_auto] gap-1 rounded-3xl p-2 shadow-inner ring-4 ring-amber-900/60 sm:min-h-[20rem] sm:gap-2 sm:p-3"
        >
            <div
                v-for="pos in ['top', 'left', 'right']"
                :key="pos"
                :class="[
                    'flex flex-col items-center justify-center',
                    pos === 'top' ? 'col-start-2 row-start-1' : pos === 'left' ? 'col-start-1 row-start-2' : 'col-start-3 row-start-2',
                ]"
            >
                <div :class="['flex flex-col items-center gap-1 rounded-xl p-1', pos === 'top' ? spot('partner') : '']">
                    <p
                        :class="[
                            'truncate rounded-full px-2 py-0.5 text-[11px] font-semibold sm:text-xs',
                            pos === 'top' ? 'max-w-40' : 'max-w-24',
                            game.actingSeats.includes(seatAt(pos)) ? 'animate-pulse bg-amber-400 text-amber-950' : 'bg-black/30',
                        ]"
                    >
                        🤖 {{ name(seatAt(pos)) }}<span v-if="pos === 'top'"> · parceiro</span>
                    </p>
                    <div v-if="pos === 'top' && game.partnerCards" class="flex gap-1">
                        <PlayingCard v-for="c in game.partnerCards" :key="c" :code="c" :manilha="game.manilha" size="sm" />
                    </div>
                    <div v-else :class="['flex', pos === 'top' ? '-space-x-6' : '-space-y-10 flex-col sm:flex-row sm:-space-x-6 sm:space-y-0']">
                        <PlayingCard v-for="n in game.cardCounts[seatAt(pos)]" :key="n" size="sm" />
                    </div>
                </div>
            </div>

            <!-- Centro: vira e cartas jogadas -->
            <div class="col-start-2 row-start-2 grid grid-cols-3 grid-rows-3 place-items-center gap-0.5">
                <div
                    v-for="s in [
                        { pos: 'top', cls: 'col-start-2 row-start-1' },
                        { pos: 'left', cls: 'col-start-1 row-start-2' },
                        { pos: 'right', cls: 'col-start-3 row-start-2' },
                        { pos: 'bottom', cls: 'col-start-2 row-start-3' },
                    ]"
                    :key="s.pos"
                    :class="[s.cls, 'transition-opacity duration-300', showingLastRound && !tablePlays[s.pos]?.winner ? 'opacity-50' : '']"
                >
                    <Transition name="card">
                        <div
                            v-if="tablePlays[s.pos]"
                            :key="`${tablePlays[s.pos].card}-${game.rounds.length}`"
                            :class="['relative rounded-lg', tablePlays[s.pos].winner ? 'ring-4 ring-amber-300' : '']"
                        >
                            <PlayingCard :code="tablePlays[s.pos].card" :manilha="game.manilha" />
                            <span
                                v-if="tablePlays[s.pos].covered"
                                class="absolute -bottom-2 left-1/2 -translate-x-1/2 rounded-full bg-black/70 px-1.5 text-[9px] font-bold uppercase"
                                >coberta</span
                            >
                        </div>
                    </Transition>
                </div>
                <div :class="['col-start-2 row-start-2 flex flex-col items-center rounded-xl p-1', spot('vira')]">
                    <PlayingCard :code="game.vira" size="sm" />
                    <p class="mt-1 text-center text-[10px] uppercase leading-tight tracking-wide text-emerald-100/80">
                        vira<br />manilha {{ game.manilha }}
                    </p>
                </div>
            </div>

            <div class="col-span-3 row-start-3 flex justify-center">
                <p :class="['rounded-full px-3 py-0.5 text-xs font-semibold', game.actingSeats.includes(0) ? 'bg-amber-400 text-amber-950' : 'bg-black/30']">
                    {{ name(0) === 'Tu' ? 'Tu' : `${name(0)} (tu)` }}
                </p>
            </div>
        </div>

        <!-- Treinador -->
        <div
            class="coach relative mt-2 rounded-2xl bg-amber-50 px-4 py-3 text-slate-900 shadow-lg ring-2 ring-amber-400"
            aria-live="polite"
        >
            <template v-if="waiting === 'done'">
                <p class="text-lg font-black">✅ Lição concluída!</p>
                <p v-if="achievement" class="mt-1 text-sm font-semibold">
                    {{ achievement.icon }} Conquista nova: <b>{{ achievement.name }}</b>
                </p>
                <div class="mt-2 flex flex-wrap gap-2">
                    <Link
                        v-if="!isLast"
                        :href="`/aprender/${lesson.next}`"
                        class="rounded-lg bg-emerald-700 px-4 py-2 font-bold text-white hover:bg-emerald-600"
                    >
                        Próxima lição →
                    </Link>
                    <button v-else class="rounded-lg bg-emerald-700 px-4 py-2 font-bold text-white hover:bg-emerald-600" @click="playForReal">
                        Jogar contra bots fáceis
                    </button>
                    <button class="rounded-lg bg-slate-200 px-4 py-2 font-bold hover:bg-slate-300" :disabled="busy" @click="restart">Repetir</button>
                    <Link href="/aprender" class="rounded-lg px-4 py-2 font-bold underline">Todas as lições</Link>
                </div>
                <p v-if="isLast && !page.props.auth?.user" class="mt-2 text-xs text-slate-600">
                    <Link href="/criar-conta" class="font-bold underline">Cria uma conta</Link> para ganhares a conquista do tutorial e entrares no ranking.
                </p>
            </template>
            <template v-else-if="waiting === 'auto'">
                <p class="text-sm italic text-slate-500">{{ game.pending ? 'A responder ao pedido…' : `${name(game.turn)} está a jogar…` }}</p>
            </template>
            <template v-else>
                <p class="text-base font-semibold leading-snug">
                    <span v-if="waiting === 'action'">👉 </span>{{ step.say }}
                </p>
                <div v-if="waiting === 'continue'" class="mt-2 text-right">
                    <button
                        class="rounded-lg bg-amber-400 px-5 py-2 font-black text-amber-950 shadow hover:bg-amber-300"
                        :disabled="busy"
                        autofocus
                        @click="advance"
                    >
                        Continuar
                    </button>
                </div>
            </template>
            <p v-if="error" class="mt-2 rounded-lg bg-red-100 px-3 py-1.5 text-sm font-semibold text-red-800">{{ error }}</p>
        </div>

        <!-- Respostas a pedidos e mão de onze -->
        <div
            v-if="game.pending && game.pending.team === 1 && expected"
            class="mt-2 flex flex-wrap items-center justify-center gap-2 rounded-xl bg-red-900/70 p-3 ring-2 ring-red-500"
        >
            <button :class="['rounded-lg bg-emerald-500 px-4 py-2 font-bold text-emerald-950', expected === 'accept' ? 'expected' : '']" :disabled="busy" @click="act('accept')">
                Aceitar
            </button>
            <button :class="['rounded-lg bg-slate-200 px-4 py-2 font-bold text-slate-900', expected === 'run' ? 'expected' : '']" :disabled="busy" @click="act('run')">
                Correr
            </button>
            <button
                v-if="game.counterRaise"
                :class="['rounded-lg bg-amber-400 px-4 py-2 font-black text-amber-950', expected === 'raise' ? 'expected' : '']"
                :disabled="busy"
                @click="act('raise')"
            >
                {{ raiseLabel(game.counterRaise) }}
            </button>
        </div>
        <div
            v-else-if="expected === 'eleven_play' || expected === 'eleven_run'"
            class="mt-2 flex flex-wrap items-center justify-center gap-2 rounded-xl bg-amber-900/60 p-3 ring-1 ring-amber-500"
        >
            <button :class="['rounded-lg bg-emerald-500 px-4 py-2 font-bold text-emerald-950', expected === 'eleven_play' ? 'expected' : '']" :disabled="busy" @click="act('eleven_play')">
                Jogar (vale 3)
            </button>
            <button :class="['rounded-lg bg-slate-200 px-4 py-2 font-bold text-slate-900', expected === 'eleven_run' ? 'expected' : '']" :disabled="busy" @click="act('eleven_run')">
                Correr (eles ganham 1)
            </button>
        </div>

        <!-- A minha mão -->
        <div
            :class="[
                'mt-2 rounded-2xl px-2 pb-2 pt-3 transition-colors duration-300',
                canPlayCards ? 'bg-amber-400/10 ring-2 ring-amber-400/70' : 'ring-2 ring-transparent',
                spot('hand'),
            ]"
        >
            <div class="flex min-h-[6.5rem] items-center justify-center gap-2 sm:min-h-[9rem] sm:gap-4">
                <div class="flex items-end gap-2 sm:gap-3">
                    <PlayingCard
                        v-for="c in game.myCards"
                        :key="c"
                        :code="c"
                        :manilha="game.manilha"
                        size="lg"
                        :clickable="canPlayCards"
                        :class="[coverMode ? 'opacity-70 ring-2 ring-sky-300' : '', canPlayCards && step.card === c ? 'expected-card' : '']"
                        @pick="playCard"
                    />
                </div>
                <div v-if="expected === 'truco' || expected === 'cover'" class="flex flex-col items-stretch gap-2">
                    <button
                        v-if="expected === 'cover'"
                        :class="[
                            'rounded-full px-3 py-2 text-xs font-bold shadow sm:px-4 sm:text-sm',
                            coverMode ? 'bg-sky-300 text-sky-950' : 'expected bg-black/30 ring-1 ring-sky-300/60 hover:bg-black/50',
                        ]"
                        :disabled="busy"
                        @click="coverMode = !coverMode"
                    >
                        {{ coverMode ? 'Escolhe a carta…' : 'Jogar coberta' }}
                    </button>
                    <button
                        v-if="expected === 'truco'"
                        :class="['expected rounded-full bg-red-600 px-5 py-2 text-lg font-black tracking-wide text-white shadow-lg hover:bg-red-500', spot('truco')]"
                        :disabled="busy"
                        @click="act('truco')"
                    >
                        {{ raiseLabel(game.nextRaise) }}
                    </button>
                </div>
            </div>
        </div>
    </main>
</template>

<style scoped>
/* Parte da mesa de que o treinador está a falar. */
.tutorial-spot {
    box-shadow: 0 0 0 3px rgb(125 211 252);
    animation: spot 1.4s ease-in-out infinite;
}
@keyframes spot {
    50% {
        box-shadow: 0 0 0 6px rgb(125 211 252 / 0.45);
    }
}

/* Botão ou carta que o guião pede. */
.expected {
    animation: expected 1.2s ease-in-out infinite;
}
@keyframes expected {
    50% {
        box-shadow: 0 0 0 6px rgb(250 204 21 / 0.55);
    }
}
.expected-card {
    transform: translateY(-0.5rem);
    box-shadow: 0 0 0 3px rgb(250 204 21);
}

.coach::before {
    content: '';
    position: absolute;
    top: -0.5rem;
    left: 50%;
    width: 1rem;
    height: 1rem;
    transform: translateX(-50%) rotate(45deg);
    background: rgb(255 251 235);
    border-left: 2px solid rgb(251 191 36);
    border-top: 2px solid rgb(251 191 36);
}

.card-enter-active,
.card-leave-active {
    transition:
        transform 0.3s ease-out,
        opacity 0.3s;
}
.card-enter-from {
    opacity: 0;
    transform: scale(0.6);
}
.card-leave-to {
    opacity: 0;
}

@media (prefers-reduced-motion: reduce) {
    *,
    *::before,
    *::after {
        animation: none !important;
        transition-duration: 0.01ms !important;
    }
}
</style>
