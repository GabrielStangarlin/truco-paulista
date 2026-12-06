<script setup>
import { computed } from 'vue';

const props = defineProps({
    code: { type: String, default: null }, // null = carta virada para baixo
    manilha: { type: String, default: null },
    size: { type: String, default: 'md' }, // sm | md | lg
    clickable: { type: Boolean, default: false },
});

defineEmits(['pick']);

const SUITS = {
    o: { symbol: '♦', red: true, name: 'ouros' },
    e: { symbol: '♠', red: false, name: 'espadas' },
    c: { symbol: '♥', red: true, name: 'copas' },
    p: { symbol: '♣', red: false, name: 'paus' },
};

const rank = computed(() => props.code?.slice(0, -1));
const suit = computed(() => (props.code ? SUITS[props.code.slice(-1)] : null));
const isManilha = computed(() => props.code && rank.value === props.manilha);

const sizes = {
    // ~20% maiores que antes; no telemóvel o aumento é menor para a mesa caber
    sm: 'w-11 h-[3.875rem] text-base sm:w-12 sm:h-[4.25rem] sm:text-lg',
    md: 'w-14 h-20 text-lg sm:w-[4.25rem] sm:h-24 sm:text-xl',
    lg: 'w-[5rem] h-[7rem] text-2xl sm:w-28 sm:h-[10.5rem] sm:text-4xl',
};
</script>

<template>
    <button
        type="button"
        :disabled="!clickable"
        :aria-label="code ? `${rank} de ${suit.name}` : 'carta virada'"
        :class="[
            sizes[size],
            'relative flex shrink-0 select-none flex-col items-center justify-center rounded-lg border font-bold shadow-md transition',
            code ? 'border-slate-300 bg-white' : 'border-emerald-200/40 bg-gradient-to-br from-rose-800 to-rose-950',
            code && suit.red ? 'text-red-600' : 'text-slate-900',
            isManilha ? 'ring-2 ring-amber-400' : '',
            clickable ? 'cursor-pointer hover:-translate-y-2 hover:shadow-xl' : 'cursor-default',
        ]"
        @click="clickable && $emit('pick', code)"
    >
        <template v-if="code">
            <span class="leading-none">{{ rank }}</span>
            <span class="leading-none">{{ suit.symbol }}</span>
            <span v-if="isManilha" class="absolute -top-2 -right-2 rounded-full bg-amber-400 px-1 text-[9px] font-black text-amber-950">M</span>
        </template>
        <span v-else class="text-rose-300/60">✦</span>
    </button>
</template>
