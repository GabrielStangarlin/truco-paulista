<script setup>
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AccountBar from '../components/AccountBar.vue';

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const form = useForm({ name: page.props.playerName ?? '', bot_level: 'medio' });

const levels = [
    { value: 'facil', label: 'Fácil', hint: 'Para aprender' },
    { value: 'medio', label: 'Médio', hint: 'Joga com bom senso' },
    { value: 'dificil', label: 'Difícil', hint: 'Faz contas e blefa' },
];

function create() {
    form.post('/salas');
}
</script>

<template>
    <Head title="Início" />
    <main class="mx-auto flex min-h-screen max-w-md flex-col px-4 py-4">
        <AccountBar />
        <div class="mb-8 mt-10 text-center">
            <p class="text-5xl">🃏</p>
            <h1 class="mt-3 text-4xl font-black tracking-tight text-amber-300">Truco Paulista</h1>
            <p class="mt-2 text-emerald-200/80">Mesa 2 contra 2 com amigos ou bots. Cria uma sala e partilha o link.</p>
        </div>

        <div v-if="page.props.flash?.success" class="mb-4 rounded-lg bg-emerald-500/20 px-4 py-3 text-sm text-emerald-100">
            {{ page.props.flash.success }}
        </div>
        <div v-if="page.props.flash?.error" class="mb-4 rounded-lg bg-red-500/20 px-4 py-3 text-sm text-red-100">
            {{ page.props.flash.error }}
        </div>

        <form class="space-y-4 rounded-2xl bg-emerald-900/60 p-6 shadow-xl ring-1 ring-emerald-700" @submit.prevent="create">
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
                <span v-if="form.errors.name" class="mt-1 block text-sm text-red-300">{{ form.errors.name }}</span>
                <span class="mt-1 block text-xs text-emerald-200/70">
                    A jogar como convidado. <Link href="/criar-conta" class="text-amber-300 underline">Cria uma conta</Link> para entrar no ranking.
                </span>
            </label>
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
            <button
                type="submit"
                :disabled="form.processing"
                class="w-full rounded-lg bg-amber-400 px-4 py-3 font-bold text-amber-950 shadow hover:bg-amber-300 disabled:opacity-50"
            >
                Criar sala privada
            </button>
        </form>

        <ul class="mt-8 space-y-1 text-sm text-emerald-200/70">
            <li>• Lugares vazios são ocupados por bots quando a partida começa.</li>
            <li>• Um amigo pode entrar a meio e ficar no lugar de um bot.</li>
            <li>• Jogo até 12 pontos, com truco, seis, nove e doze.</li>
            <li>• Com conta, cada partida terminada conta para o <Link href="/ranking" class="underline">ranking</Link>.</li>
        </ul>
    </main>
</template>
