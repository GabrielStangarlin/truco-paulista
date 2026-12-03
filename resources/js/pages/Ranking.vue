<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AccountBar from '../components/AccountBar.vue';

defineProps({ players: Array, me: Object });

const medals = { 1: '🥇', 2: '🥈', 3: '🥉' };
</script>

<template>
    <Head title="Ranking" />
    <main class="mx-auto min-h-screen max-w-2xl px-4 py-4">
        <AccountBar />

        <h1 class="mt-8 text-center text-3xl font-black text-amber-300">🏆 Ranking</h1>
        <p class="mt-2 text-center text-sm text-emerald-200/80">
            Todos começam com 1000 pontos. Ganhar a uma equipa mais forte vale mais; contra bots vale metade.
        </p>

        <p v-if="me" class="mt-4 rounded-lg bg-black/30 px-4 py-2 text-center text-sm ring-1 ring-emerald-700">
            <template v-if="me.position">Estás em <b class="text-amber-300">{{ me.position }}.º</b> com {{ me.rating }} pontos.</template>
            <template v-else>Ainda não tens partidas a contar. Joga uma partida até ao fim para entrares no ranking.</template>
        </p>
        <p v-else class="mt-4 rounded-lg bg-black/30 px-4 py-2 text-center text-sm ring-1 ring-emerald-700">
            Como convidado não entras no ranking.
            <Link href="/criar-conta" class="text-amber-300 underline">Cria uma conta</Link> para somar pontos.
        </p>

        <div class="mt-6 overflow-hidden rounded-2xl bg-emerald-900/60 ring-1 ring-emerald-700">
            <table class="w-full text-sm">
                <thead class="bg-black/30 text-left text-xs uppercase tracking-wide text-emerald-200/70">
                    <tr>
                        <th class="px-3 py-2">#</th>
                        <th class="px-3 py-2">Jogador</th>
                        <th class="px-3 py-2 text-right">Pontos</th>
                        <th class="hidden px-3 py-2 text-right sm:table-cell">Partidas</th>
                        <th class="px-3 py-2 text-right">Vitórias</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="p in players"
                        :key="p.id"
                        :class="['border-t border-emerald-800', me?.id === p.id ? 'bg-amber-400/15' : '']"
                    >
                        <td class="px-3 py-2 font-bold">{{ medals[p.position] ?? p.position }}</td>
                        <td class="px-3 py-2">
                            <Link :href="`/jogadores/${p.id}`" class="hover:text-amber-300 hover:underline">{{ p.name }}</Link>
                        </td>
                        <td class="px-3 py-2 text-right font-bold text-amber-300">{{ p.rating }}</td>
                        <td class="hidden px-3 py-2 text-right sm:table-cell">{{ p.matches }}</td>
                        <td class="px-3 py-2 text-right">{{ p.winRate }}%</td>
                    </tr>
                    <tr v-if="players.length === 0">
                        <td colspan="5" class="px-3 py-8 text-center text-emerald-200/70">Ainda ninguém terminou uma partida com conta. Sê o primeiro!</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </main>
</template>
