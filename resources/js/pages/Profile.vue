<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AccountBar from '../components/AccountBar.vue';

import { computed } from 'vue';

const props = defineProps({ player: Object, stats: Object, history: Array, achievements: { type: Array, default: () => [] } });

const unlockedCount = computed(() => props.achievements.filter((a) => a.unlockedAt).length);

const dateFormat = new Intl.DateTimeFormat('pt-PT', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });

function formatDate(iso) {
    return dateFormat.format(new Date(iso));
}

function since(iso) {
    return new Intl.DateTimeFormat('pt-PT', { month: 'long', year: 'numeric' }).format(new Date(iso));
}
</script>

<template>
    <Head :title="player.name" />
    <main class="mx-auto min-h-screen max-w-2xl px-4 py-4">
        <AccountBar />

        <section class="mt-8 text-center">
            <h1 class="text-3xl font-black text-amber-300">{{ player.name }}</h1>
            <p class="mt-1 text-sm text-emerald-200/80">Joga desde {{ since(player.since) }}</p>
        </section>

        <!-- Nível e barra de XP -->
        <section v-if="player.level" class="mt-6 rounded-xl bg-emerald-900/60 p-4 ring-1 ring-emerald-700">
            <div class="flex items-baseline justify-between gap-2">
                <p class="text-lg font-black">
                    Nível {{ player.level.level }} · <span class="text-amber-300">{{ player.level.title }}</span>
                </p>
                <p class="text-xs text-emerald-200/70">{{ player.level.xp }} XP no total</p>
            </div>
            <div class="mt-2 h-2 overflow-hidden rounded-full bg-emerald-950">
                <div class="h-full bg-amber-400" :style="{ width: `${player.level.percent}%` }"></div>
            </div>
            <p class="mt-1 text-xs text-emerald-200/70">{{ player.level.current }} de {{ player.level.needed }} XP para o nível {{ player.level.level + 1 }}</p>
        </section>

        <div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-xl bg-emerald-900/60 p-3 text-center ring-1 ring-emerald-700">
                <p class="text-xs uppercase text-emerald-200/70">Pontos</p>
                <p class="text-2xl font-black text-amber-300">{{ player.rating }}</p>
                <p class="text-xs text-emerald-200/70">máximo {{ player.ratingPeak }}</p>
            </div>
            <div class="rounded-xl bg-emerald-900/60 p-3 text-center ring-1 ring-emerald-700">
                <p class="text-xs uppercase text-emerald-200/70">Posição</p>
                <p class="text-2xl font-black">{{ player.position ? `${player.position}.º` : '—' }}</p>
                <p class="text-xs text-emerald-200/70">{{ stats.rated }} a contar</p>
            </div>
            <div class="rounded-xl bg-emerald-900/60 p-3 text-center ring-1 ring-emerald-700">
                <p class="text-xs uppercase text-emerald-200/70">Vitórias</p>
                <p class="text-2xl font-black">{{ stats.won }}<span class="text-base text-emerald-200/70"> / {{ stats.played }}</span></p>
                <p class="text-xs text-emerald-200/70">{{ stats.winRate }}% · {{ stats.lost }} derrotas</p>
            </div>
            <div class="rounded-xl bg-emerald-900/60 p-3 text-center ring-1 ring-emerald-700">
                <p class="text-xs uppercase text-emerald-200/70">Trucos pedidos</p>
                <p class="text-2xl font-black">{{ stats.trucos }}</p>
                <p class="text-xs text-emerald-200/70">inclui seis, nove e doze</p>
            </div>
        </div>

        <h2 class="mt-8 text-lg font-bold">Conquistas <span class="text-sm font-normal text-emerald-200/70">{{ unlockedCount }} de {{ achievements.length }}</span></h2>
        <ul class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3">
            <li
                v-for="a in achievements"
                :key="a.key"
                :class="['rounded-xl p-3 ring-1', a.unlockedAt ? 'bg-amber-400/10 ring-amber-400/40' : 'bg-emerald-950/60 opacity-50 ring-emerald-800']"
                :title="a.unlockedAt ? `Desbloqueada a ${formatDate(a.unlockedAt)}` : 'Ainda por desbloquear'"
            >
                <p class="text-2xl" :class="a.unlockedAt ? '' : 'grayscale'">{{ a.icon }}</p>
                <p class="mt-1 text-sm font-bold">{{ a.name }}</p>
                <p class="text-xs text-emerald-200/70">{{ a.description }}</p>
            </li>
        </ul>

        <h2 class="mt-8 text-lg font-bold">Últimas partidas</h2>
        <ul class="mt-2 space-y-2">
            <li
                v-for="m in history"
                :key="m.id"
                :class="['rounded-xl p-3 ring-1', m.won ? 'bg-amber-400/10 ring-amber-400/40' : 'bg-red-500/10 ring-red-400/30']"
            >
                <div class="flex items-center justify-between gap-2">
                    <p class="font-bold">
                        {{ m.won ? 'Vitória' : 'Derrota' }} {{ m.score[0] }} a {{ m.score[1] }}
                    </p>
                    <p class="text-sm">
                        <span v-if="m.ratingChange !== null" :class="m.ratingChange >= 0 ? 'text-emerald-300' : 'text-red-300'">
                            {{ m.ratingChange >= 0 ? '+' : '' }}{{ m.ratingChange }} pts
                        </span>
                        <span v-else class="text-emerald-200/60" title="Entrou a meio da partida">não contou</span>
                        <span v-if="m.xp" class="ml-2 text-amber-300">+{{ m.xp }} XP</span>
                    </p>
                </div>
                <p class="mt-1 text-sm text-emerald-100/80">
                    <template v-if="m.partner">
                        Com
                        <Link v-if="m.partner.userId" :href="`/jogadores/${m.partner.userId}`" class="underline">{{ m.partner.name }}</Link>
                        <span v-else>{{ m.partner.name }}{{ m.partner.bot ? ' 🤖' : '' }}</span>
                    </template>
                    contra
                    <template v-for="(o, i) in m.opponents" :key="i">
                        <span v-if="i > 0"> e </span>
                        <Link v-if="o.userId" :href="`/jogadores/${o.userId}`" class="underline">{{ o.name }}</Link>
                        <span v-else>{{ o.name }}{{ o.bot ? ' 🤖' : '' }}</span>
                    </template>
                </p>
                <p class="mt-1 text-xs text-emerald-200/60">{{ formatDate(m.date) }} · {{ m.trucos }} truco{{ m.trucos === 1 ? '' : 's' }} pedido{{ m.trucos === 1 ? '' : 's' }}</p>
            </li>
            <li v-if="history.length === 0" class="rounded-xl bg-emerald-900/60 p-6 text-center text-emerald-200/70 ring-1 ring-emerald-700">
                Ainda sem partidas terminadas.
            </li>
        </ul>
    </main>
</template>
