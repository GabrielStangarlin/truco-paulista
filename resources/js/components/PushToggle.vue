<script setup>
import { disablePush, enablePush, push } from '../pwa/push.js';

// "card": convite com explicação (fila, sala de espera). "icon": sino no topo da mesa.
defineProps({
    variant: { type: String, default: 'card' },
    // Texto do convite, conforme o ecrã.
    text: { type: String, default: 'Avisa-me no telemóvel quando for a minha vez.' },
});

function toggle() {
    if (push.status === 'on') disablePush();
    else enablePush();
}
</script>

<template>
    <!-- Sino no topo da mesa -->
    <button
        v-if="variant === 'icon' && (push.status === 'on' || push.status === 'off')"
        class="rounded-full bg-black/30 px-2.5 py-1 text-sm ring-1 ring-emerald-700 hover:bg-black/50 disabled:opacity-50"
        :aria-label="push.status === 'on' ? 'Desligar notificações' : 'Ligar notificações'"
        :title="push.status === 'on' ? 'Notificações ligadas (toca para desligar)' : 'Avisa-me quando for a minha vez'"
        :disabled="push.busy"
        @click="toggle"
    >
        {{ push.status === 'on' ? '🔔' : '🔕' }}
    </button>

    <!-- Convite com explicação -->
    <div
        v-else-if="variant === 'card' && ['off', 'ios-install', 'denied'].includes(push.status)"
        class="w-full rounded-xl bg-emerald-900/60 p-3 text-left text-sm text-emerald-100 ring-1 ring-emerald-700"
    >
        <template v-if="push.status === 'off'">
            <div class="flex items-center gap-3">
                <span class="text-2xl">🔔</span>
                <p class="flex-1">{{ text }} Podes mudar de app à vontade.</p>
                <button
                    class="shrink-0 rounded-lg bg-amber-400 px-3 py-1.5 font-bold text-amber-950 hover:bg-amber-300 disabled:opacity-50"
                    :disabled="push.busy"
                    @click="toggle"
                >
                    Ativar
                </button>
            </div>
            <p v-if="push.error" class="mt-2 text-xs text-red-200">{{ push.error }}</p>
        </template>
        <p v-else-if="push.status === 'ios-install'">
            🔔 No iPhone, para receberes avisos, instala primeiro o jogo: botão <b>Partilhar</b> → <b>Adicionar ao ecrã principal</b>, e
            abre-o a partir do ícone.
        </p>
        <p v-else class="text-emerald-200/80">
            🔕 As notificações estão bloqueadas neste browser. Para as receberes, permite-as nas definições do site.
        </p>
    </div>
</template>
