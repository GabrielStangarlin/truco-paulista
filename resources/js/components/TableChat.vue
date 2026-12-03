<script setup>
import { nextTick, ref, watch } from 'vue';

const props = defineProps({
    messages: { type: Array, default: () => [] },
    mySeat: { type: Number, default: null },
    sending: { type: Boolean, default: false },
    error: { type: String, default: null },
});

const emit = defineEmits(['send', 'close']);

// Frases rápidas: um toque e está dito.
const PHRASES = ['TRUCO, LADRÃO!', 'Vem pra cá!', 'Tá com medo?', 'Boa, parceiro!', 'Desce o pau!', 'Corre não!', 'Que sorte…', 'Bom jogo!'];

const text = ref('');
const list = ref(null);

function send(body) {
    const clean = body.trim();
    if (!clean || props.sending) return;
    emit('send', 'text', clean);
    if (body === text.value) text.value = '';
}

function teamClass(seat) {
    return seat % 2 === (props.mySeat ?? 0) % 2 ? 'text-amber-300' : 'text-red-300';
}

// Mantém a conversa no fim quando chega mensagem nova.
watch(
    () => props.messages.length,
    async () => {
        await nextTick();
        if (list.value) list.value.scrollTop = list.value.scrollHeight;
    },
    { immediate: true },
);
</script>

<template>
    <div class="flex h-full flex-col">
        <div class="flex items-center justify-between border-b border-emerald-700/60 px-4 py-2">
            <p class="font-bold">💬 Conversa da mesa</p>
            <button class="rounded-full px-2 text-xl leading-none text-emerald-200/80 hover:text-white" aria-label="Fechar conversa" @click="emit('close')">×</button>
        </div>

        <div ref="list" class="flex-1 space-y-1.5 overflow-y-auto px-4 py-3 text-sm">
            <p v-if="!messages.length" class="text-center text-emerald-200/60">Ainda ninguém disse nada. Provoca os adversários!</p>
            <p v-for="m in messages" :key="m.id" :class="m.seat === mySeat ? 'text-right' : ''">
                <span :class="['font-semibold', teamClass(m.seat)]">{{ m.seat === mySeat ? 'Tu' : m.name }}:</span>
                <span :class="['ml-1', m.kind === 'emoji' ? 'text-2xl align-middle' : '']">{{ m.body }}</span>
            </p>
        </div>

        <div class="border-t border-emerald-700/60 px-3 py-2">
            <div class="-mx-1 flex gap-1.5 overflow-x-auto pb-2">
                <button
                    v-for="p in PHRASES"
                    :key="p"
                    class="shrink-0 rounded-full bg-black/30 px-3 py-1 text-xs ring-1 ring-emerald-700 hover:bg-black/50 disabled:opacity-50"
                    :disabled="sending"
                    @click="send(p)"
                >
                    {{ p }}
                </button>
            </div>
            <form class="flex gap-2" @submit.prevent="send(text)">
                <input
                    v-model="text"
                    maxlength="120"
                    placeholder="Escreve uma mensagem…"
                    class="min-w-0 flex-1 rounded-lg border-0 bg-emerald-950 px-3 py-2 text-sm ring-1 ring-emerald-700 focus:ring-2 focus:ring-amber-400"
                />
                <button class="rounded-lg bg-amber-400 px-4 text-sm font-bold text-amber-950 hover:bg-amber-300 disabled:opacity-50" :disabled="sending || !text.trim()">
                    Enviar
                </button>
            </form>
            <p v-if="error" class="mt-1 text-xs text-red-300">{{ error }}</p>
        </div>
    </div>
</template>
