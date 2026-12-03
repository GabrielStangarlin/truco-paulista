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
            <Link href="/ranking" class="rounded-full bg-black/30 px-3 py-1 ring-1 ring-emerald-700 hover:bg-black/50">🏆 Ranking</Link>
            <template v-if="user">
                <Link :href="`/jogadores/${user.id}`" class="rounded-full bg-black/30 px-3 py-1 ring-1 ring-emerald-700 hover:bg-black/50">
                    {{ user.name }} · <span class="font-bold text-amber-300">{{ user.rating }}</span>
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
