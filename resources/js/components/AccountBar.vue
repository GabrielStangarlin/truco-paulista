<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

// Barra do topo: conta do jogador (ou entrar/criar conta) e atalho para o ranking.
const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);

function logout() {
    router.post('/sair');
}
</script>

<template>
    <nav class="flex flex-wrap items-center justify-between gap-2 text-sm">
        <Link href="/" class="font-black text-amber-300">🃏 Truco</Link>
        <div class="flex flex-wrap items-center gap-2">
            <Link href="/aprender" class="rounded-full bg-black/30 px-3 py-1 ring-1 ring-emerald-700 hover:bg-black/50">🎓 <span class="hidden sm:inline">Aprender</span></Link>
            <Link href="/ranking" class="rounded-full bg-black/30 px-3 py-1 ring-1 ring-emerald-700 hover:bg-black/50">🏆 Ranking</Link>
            <template v-if="user">
                <Link
                    :href="`/jogadores/${user.id}`"
                    class="flex items-center gap-2 rounded-full bg-black/30 px-3 py-1 ring-1 ring-emerald-700 hover:bg-black/50"
                    :title="user.level ? `${user.level.title} · ${user.level.current} de ${user.level.needed} XP para o nível ${user.level.level + 1}` : ''"
                >
                    <span v-if="user.level" class="flex items-center gap-1">
                        <span class="rounded-full bg-amber-400 px-1.5 text-xs font-black text-amber-950">Nv {{ user.level.level }}</span>
                        <!-- Barra de XP até ao próximo nível -->
                        <span class="hidden h-1.5 w-12 overflow-hidden rounded-full bg-emerald-950 sm:block">
                            <span class="block h-full bg-amber-400" :style="{ width: `${user.level.percent}%` }"></span>
                        </span>
                    </span>
                    <span>{{ user.name }} · <span class="font-bold text-amber-300">{{ user.rating }}</span></span>
                </Link>
                <button class="text-emerald-200/80 underline hover:text-white" @click="logout">Sair da conta</button>
            </template>
            <template v-else>
                <Link href="/entrar" class="text-emerald-100 underline hover:text-white">Entrar</Link>
                <Link href="/criar-conta" class="rounded-full bg-amber-400 px-3 py-1 font-bold text-amber-950 hover:bg-amber-300">Criar conta</Link>
            </template>
        </div>
    </nav>
</template>
