<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { applyUpdate, promptInstall, pwa } from '../pwa/register.js';

const page = usePage();

// O botão "Instalar" só aparece no início, para não atrapalhar a mesa.
const showInstall = computed(() => pwa.installEvent !== null && !pwa.updateReady && page.url.split('?')[0] === '/');
</script>

<template>
    <div class="pointer-events-none fixed inset-x-0 bottom-0 z-50 flex justify-center p-3">
        <div
            v-if="pwa.updateReady"
            class="pointer-events-auto flex items-center gap-3 rounded-xl border border-yellow-400/40 bg-emerald-900/95 px-4 py-3 text-sm shadow-xl backdrop-blur"
            role="status"
        >
            <span>Há uma nova versão do jogo.</span>
            <button type="button" class="rounded-lg bg-yellow-400 px-3 py-1.5 font-semibold text-emerald-950 hover:bg-yellow-300" @click="applyUpdate">
                Atualizar
            </button>
            <button type="button" class="text-emerald-300 hover:text-emerald-100" aria-label="Fechar" @click="pwa.updateReady = false">✕</button>
        </div>
        <div
            v-else-if="showInstall"
            class="pointer-events-auto flex items-center gap-3 rounded-xl border border-emerald-700 bg-emerald-900/95 px-4 py-3 text-sm shadow-xl backdrop-blur"
        >
            <img src="/icons/icon-192.png" alt="" class="h-8 w-8 rounded-lg" />
            <span>Instala o Truco no ecrã principal.</span>
            <button type="button" class="rounded-lg bg-yellow-400 px-3 py-1.5 font-semibold text-emerald-950 hover:bg-yellow-300" @click="promptInstall">
                Instalar
            </button>
            <button type="button" class="text-emerald-300 hover:text-emerald-100" aria-label="Fechar" @click="pwa.installEvent = null">✕</button>
        </div>
    </div>
</template>
