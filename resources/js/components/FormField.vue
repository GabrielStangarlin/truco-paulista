<script setup>
// Campo de formulário com etiqueta e erro, no estilo da mesa.
defineProps({ label: String, error: String, type: { type: String, default: 'text' }, autocomplete: String, maxlength: [String, Number] });
const model = defineModel();
</script>

<template>
    <label class="block">
        <span class="text-sm font-semibold text-emerald-100">{{ label }}</span>
        <input
            v-model="model"
            :type="type"
            :autocomplete="autocomplete"
            :maxlength="maxlength"
            required
            class="mt-1 w-full rounded-lg border-0 bg-emerald-950 px-3 py-2 text-white ring-1 ring-emerald-700 focus:ring-2 focus:ring-amber-400"
        />
        <span v-if="error" class="mt-1 block text-sm text-red-300">{{ error }}</span>
    </label>
</template>
