<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AccountBar from '../../components/AccountBar.vue';
import FormField from '../../components/FormField.vue';

const props = defineProps({ token: String, email: String });
const form = useForm({ token: props.token, email: props.email ?? '', password: '', password_confirmation: '' });

function submit() {
    form.post('/redefinir-palavra-passe', { onFinish: () => form.reset('password', 'password_confirmation') });
}
</script>

<template>
    <Head title="Nova palavra-passe" />
    <main class="mx-auto flex min-h-screen max-w-md flex-col px-4 py-4">
        <AccountBar />
        <div class="flex flex-1 flex-col justify-center py-8">
            <h1 class="text-center text-3xl font-black text-amber-300">Nova palavra-passe</h1>
            <p class="mt-2 text-center text-emerald-200/80">Escolhe uma palavra-passe com pelo menos 8 caracteres.</p>

            <form class="mt-6 space-y-4 rounded-2xl bg-emerald-900/60 p-6 shadow-xl ring-1 ring-emerald-700" @submit.prevent="submit">
                <FormField v-model="form.email" label="Email" type="email" autocomplete="email" :error="form.errors.email" />
                <FormField v-model="form.password" label="Nova palavra-passe" type="password" autocomplete="new-password" :error="form.errors.password" />
                <FormField v-model="form.password_confirmation" label="Repete a palavra-passe" type="password" autocomplete="new-password" />
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-full rounded-lg bg-amber-400 px-4 py-3 font-bold text-amber-950 shadow hover:bg-amber-300 disabled:opacity-50"
                >
                    Guardar e entrar
                </button>
            </form>

            <p class="mt-4 text-center text-sm text-emerald-200/80">
                O link expirou? <Link href="/recuperar-palavra-passe" class="text-amber-300 underline">Pede outro</Link>
            </p>
        </div>
    </main>
</template>
