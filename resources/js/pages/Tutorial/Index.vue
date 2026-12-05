<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import AccountBar from '../../components/AccountBar.vue';

const props = defineProps({
    lessons: { type: Array, required: true },
    // Conquista do tutorial ganha agora (quem acabou como convidado e entrou na conta).
    achievement: { type: Object, default: null },
});

const doneCount = computed(() => props.lessons.filter((l) => l.done).length);
// A primeira lição por fazer é a sugerida.
const nextLesson = computed(() => props.lessons.find((l) => !l.done) ?? null);
</script>

<template>
    <Head title="Aprender a jogar" />
    <main class="mx-auto flex min-h-screen max-w-md flex-col px-4 py-4">
        <AccountBar />

        <div class="mb-6 mt-8 text-center">
            <p class="text-5xl">🎓</p>
            <h1 class="mt-3 text-3xl font-black tracking-tight text-amber-300">Aprender a jogar</h1>
            <p class="mt-2 text-emerald-200/80">
                Seis lições curtas, com mãos preparadas e um treinador a explicar cada jogada. Em 10 minutos ficas pronto para a mesa.
            </p>
        </div>

        <div v-if="achievement" class="mb-4 rounded-lg bg-amber-400/20 px-4 py-3 text-sm text-amber-100 ring-1 ring-amber-400/50">
            {{ achievement.icon }} Conquista nova: <b>{{ achievement.name }}</b>
        </div>

        <div class="mb-4 flex items-center gap-3">
            <span class="h-2 flex-1 overflow-hidden rounded-full bg-emerald-950">
                <span class="block h-full bg-amber-400 transition-all" :style="{ width: `${Math.round((100 * doneCount) / lessons.length)}%` }"></span>
            </span>
            <span class="text-sm text-emerald-200/80">{{ doneCount }}/{{ lessons.length }}</span>
        </div>

        <ol class="space-y-2">
            <li v-for="l in lessons" :key="l.number">
                <Link
                    :href="`/aprender/${l.number}`"
                    :class="[
                        'flex items-center gap-3 rounded-xl px-4 py-3 ring-1 transition',
                        nextLesson?.number === l.number
                            ? 'bg-amber-400/15 ring-2 ring-amber-400 hover:bg-amber-400/25'
                            : 'bg-emerald-900/60 ring-emerald-700 hover:ring-amber-400',
                    ]"
                >
                    <span class="text-2xl">{{ l.done ? '✅' : l.icon }}</span>
                    <span class="flex-1">
                        <span class="block font-bold">{{ l.number }}. {{ l.title }}</span>
                        <span class="block text-xs text-emerald-200/70">{{ l.summary }}</span>
                    </span>
                    <span v-if="nextLesson?.number === l.number" class="rounded-full bg-amber-400 px-3 py-1 text-xs font-bold text-amber-950">
                        {{ doneCount ? 'Continuar' : 'Começar' }}
                    </span>
                </Link>
            </li>
        </ol>

        <p v-if="!nextLesson" class="mt-6 rounded-xl bg-emerald-900/60 px-4 py-3 text-center text-sm ring-1 ring-emerald-700">
            Fizeste todas as lições! <Link href="/" class="font-bold text-amber-300 underline">Vai jogar</Link> com pessoas ou contra os bots.
        </p>
        <p v-else-if="!$page.props.auth?.user" class="mt-6 text-center text-xs text-emerald-200/70">
            Não precisas de conta. Com conta, acabar o tutorial dá a conquista 🎓 Aluno aplicado.
        </p>
    </main>
</template>
