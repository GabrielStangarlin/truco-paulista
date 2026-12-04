<script setup>
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AccountBar from '../components/AccountBar.vue';

defineProps({
    publicRooms: { type: Array, default: () => [] },
    // Missões do dia (só contas; null para convidados).
    missions: { type: Array, default: null },
});

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const form = useForm({ name: page.props.playerName ?? '', bot_level: 'medio', bot_talk: true, private: true });

const levels = [
    { value: 'facil', label: 'Fácil', hint: 'Para aprender' },
    { value: 'medio', label: 'Médio', hint: 'Joga com bom senso' },
    { value: 'dificil', label: 'Difícil', hint: 'Faz contas e blefa' },
];

const queueForm = useForm({ name: '' });

function create() {
    form.post('/salas');
}

// "Jogar agora": entra na fila automática com o mesmo nome.
function playNow() {
    queueForm.name = form.name;
    queueForm.post('/fila');
}

const nameError = computed(() => form.errors.name ?? queueForm.errors.name);
</script>

<template>
    <Head title="Início" />
    <main class="mx-auto flex min-h-screen max-w-md flex-col px-4 py-4">
        <AccountBar />
        <div class="mb-8 mt-10 text-center">
            <p class="text-5xl">🃏</p>
            <h1 class="mt-3 text-4xl font-black tracking-tight text-amber-300">Truco Paulista</h1>
            <p class="mt-2 text-emerald-200/80">Mesa 2 contra 2 com amigos ou bots. Joga já com quem estiver online, ou cria uma sala e partilha o link.</p>
        </div>

        <div v-if="page.props.flash?.success" class="mb-4 rounded-lg bg-emerald-500/20 px-4 py-3 text-sm text-emerald-100">
            {{ page.props.flash.success }}
        </div>
        <div v-if="page.props.flash?.error" class="mb-4 rounded-lg bg-red-500/20 px-4 py-3 text-sm text-red-100">
            {{ page.props.flash.error }}
        </div>

        <!-- Para quem nunca jogou: tutorial guiado -->
        <Link
            href="/aprender"
            class="mb-4 flex items-center gap-3 rounded-2xl bg-sky-500/15 px-4 py-3 ring-1 ring-sky-400/50 transition hover:bg-sky-500/25"
        >
            <span class="text-3xl">🎓</span>
            <span class="flex-1">
                <span class="block font-bold text-sky-100">Nunca jogaste truco?</span>
                <span class="block text-xs text-sky-100/80">Aprende em 6 lições curtas, com um treinador a explicar cada jogada.</span>
            </span>
            <span class="rounded-full bg-sky-300 px-3 py-1 text-xs font-bold text-sky-950">Aprender</span>
        </Link>

        <section class="mb-6 space-y-4 rounded-2xl bg-emerald-900/60 p-6 shadow-xl ring-1 ring-emerald-700">
            <p v-if="user" class="text-sm text-emerald-100">
                Vais jogar como <b class="text-amber-300">{{ user.name }}</b>. A partida conta para o ranking.
            </p>
            <label v-else class="block">
                <span class="text-sm font-semibold text-emerald-100">O teu nome</span>
                <input
                    v-model="form.name"
                    maxlength="20"
                    required
                    class="mt-1 w-full rounded-lg border-0 bg-emerald-950 px-3 py-2 text-white ring-1 ring-emerald-700 focus:ring-2 focus:ring-amber-400"
                    placeholder="Ex.: Gabriel"
                />
                <span v-if="nameError" class="mt-1 block text-sm text-red-300">{{ nameError }}</span>
                <span class="mt-1 block text-xs text-emerald-200/70">
                    A jogar como convidado. <Link href="/criar-conta" class="text-amber-300 underline">Cria uma conta</Link> para entrar no ranking.
                </span>
            </label>
            <button
                type="button"
                :disabled="queueForm.processing"
                class="w-full rounded-lg bg-amber-400 px-4 py-4 text-lg font-black text-amber-950 shadow hover:bg-amber-300 disabled:opacity-50"
                @click="playNow"
            >
                ⚡ Jogar agora
            </button>
            <p class="text-center text-xs text-emerald-200/70">
                Juntamos-te a pessoas com pontos parecidos. Se em 30 s não houver gente suficiente, os bots completam a mesa.
            </p>
        </section>

        <form class="space-y-4 rounded-2xl bg-emerald-900/60 p-6 shadow-xl ring-1 ring-emerald-700" @submit.prevent="create">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-emerald-200/80">Ou cria a tua sala</h2>
            <fieldset>
                <legend class="text-sm font-semibold text-emerald-100">Nível dos bots</legend>
                <div class="mt-1 grid grid-cols-3 gap-2">
                    <label
                        v-for="level in levels"
                        :key="level.value"
                        :class="[
                            'cursor-pointer rounded-lg px-2 py-2 text-center ring-1 transition',
                            form.bot_level === level.value
                                ? 'bg-amber-400 text-amber-950 ring-amber-300'
                                : 'bg-emerald-950 text-emerald-100 ring-emerald-700 hover:ring-amber-400',
                        ]"
                    >
                        <input v-model="form.bot_level" type="radio" name="bot_level" :value="level.value" class="sr-only" />
                        <span class="block text-sm font-bold">{{ level.label }}</span>
                        <span class="block text-xs opacity-80">{{ level.hint }}</span>
                    </label>
                </div>
                <span v-if="form.errors.bot_level" class="mt-1 block text-sm text-red-300">{{ form.errors.bot_level }}</span>
            </fieldset>
            <fieldset class="space-y-2">
                <legend class="text-sm font-semibold text-emerald-100">Opções da sala</legend>
                <label class="flex cursor-pointer items-start gap-3 rounded-lg bg-emerald-950 px-3 py-2 ring-1 ring-emerald-700">
                    <input v-model="form.bot_talk" type="checkbox" class="mt-1 rounded border-emerald-700 bg-emerald-950 text-amber-400" />
                    <span>
                        <span class="block text-sm font-bold text-emerald-50">Bots falam na mesa</span>
                        <span class="block text-xs text-emerald-200/70">Provocações e comentários no balão.</span>
                    </span>
                </label>
                <label class="flex cursor-pointer items-start gap-3 rounded-lg bg-emerald-950 px-3 py-2 ring-1 ring-emerald-700">
                    <input v-model="form.private" type="checkbox" class="mt-1 rounded border-emerald-700 bg-emerald-950 text-amber-400" />
                    <span>
                        <span class="block text-sm font-bold text-emerald-50">Sala privada</span>
                        <span class="block text-xs text-emerald-200/70">Só entra quem tem o link. Desliga para aparecer nas salas abertas.</span>
                    </span>
                </label>
            </fieldset>
            <button
                type="submit"
                :disabled="form.processing"
                class="w-full rounded-lg bg-emerald-700 px-4 py-3 font-bold text-white shadow ring-1 ring-emerald-500 hover:bg-emerald-600 disabled:opacity-50"
            >
                {{ form.private ? 'Criar sala privada' : 'Criar sala aberta' }}
            </button>
        </form>

        <section v-if="missions && missions.length" class="mt-8">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-emerald-200/80">Missões de hoje</h2>
            <ul class="mt-2 space-y-2">
                <li
                    v-for="m in missions"
                    :key="m.key"
                    :class="['rounded-xl px-4 py-3 ring-1', m.done ? 'bg-amber-400/10 ring-amber-400/40' : 'bg-emerald-900/60 ring-emerald-700']"
                >
                    <div class="flex items-center justify-between gap-3 text-sm">
                        <span :class="m.done ? 'text-emerald-200/70 line-through' : 'text-emerald-50'">{{ m.done ? '✅ ' : '' }}{{ m.text }}</span>
                        <span class="shrink-0 font-bold text-amber-300">+{{ m.xp }} XP</span>
                    </div>
                    <div class="mt-2 flex items-center gap-2">
                        <span class="h-1.5 flex-1 overflow-hidden rounded-full bg-emerald-950">
                            <span class="block h-full bg-amber-400" :style="{ width: `${Math.round((100 * m.progress) / m.target)}%` }"></span>
                        </span>
                        <span class="text-xs text-emerald-200/70">{{ m.progress }}/{{ m.target }}</span>
                    </div>
                </li>
            </ul>
            <p class="mt-2 text-xs text-emerald-200/60">Novas missões todos os dias à meia-noite (hora de Lisboa).</p>
        </section>
        <p v-else-if="!user" class="mt-8 rounded-xl bg-emerald-900/60 px-4 py-3 text-center text-sm text-emerald-200/80 ring-1 ring-emerald-700">
            <Link href="/criar-conta" class="text-amber-300 underline">Cria uma conta</Link> para ganhar XP, subir de nível e fazer missões diárias.
        </p>

        <section v-if="publicRooms.length" class="mt-8">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-emerald-200/80">Salas abertas</h2>
            <ul class="mt-2 space-y-2">
                <li v-for="room in publicRooms" :key="room.code">
                    <Link
                        :href="`/s/${room.code}`"
                        class="flex items-center justify-between gap-3 rounded-xl bg-emerald-900/60 px-4 py-3 ring-1 ring-emerald-700 hover:ring-amber-400"
                    >
                        <span>
                            <span class="block font-bold">Mesa de {{ room.host ?? 'anfitrião' }}</span>
                            <span class="block text-xs text-emerald-200/70">
                                {{ room.playing ? 'A decorrer' : 'À espera' }} · {{ room.players }} {{ room.players === 1 ? 'pessoa' : 'pessoas' }} ·
                                bots {{ room.botLevel.toLowerCase() }}
                            </span>
                        </span>
                        <span class="rounded-full bg-amber-400 px-3 py-1 text-xs font-bold text-amber-950">
                            {{ room.open }} {{ room.open === 1 ? 'lugar' : 'lugares' }}
                        </span>
                    </Link>
                </li>
            </ul>
        </section>

        <ul class="mt-8 space-y-1 text-sm text-emerald-200/70">
            <li>• Lugares vazios são ocupados por bots quando a partida começa.</li>
            <li>• Um amigo pode entrar a meio e ficar no lugar de um bot.</li>
            <li>• Jogo até 12 pontos, com truco, seis, nove e doze.</li>
            <li>• Com conta, cada partida terminada conta para o <Link href="/ranking" class="underline">ranking</Link>.</li>
        </ul>
    </main>
</template>
