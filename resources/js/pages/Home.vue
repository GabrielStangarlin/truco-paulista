<script setup>
import { Head, useForm, usePage } from '@inertiajs/vue3';

const page = usePage();
const form = useForm({ name: page.props.playerName ?? '' });

function create() {
    form.post('/salas');
}
</script>

<template>
    <Head title="Início" />
    <main class="mx-auto flex min-h-screen max-w-md flex-col justify-center px-4 py-12">
        <div class="mb-8 text-center">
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
            <label class="block">
                <span class="text-sm font-semibold text-emerald-100">O teu nome</span>
                <input
                    v-model="form.name"
                    maxlength="20"
                    required
                    class="mt-1 w-full rounded-lg border-0 bg-emerald-950 px-3 py-2 text-white ring-1 ring-emerald-700 focus:ring-2 focus:ring-amber-400"
                    placeholder="Ex.: Gabriel"
                />
                <span v-if="form.errors.name" class="mt-1 block text-sm text-red-300">{{ form.errors.name }}</span>
            </label>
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
        </ul>
    </main>
</template>
