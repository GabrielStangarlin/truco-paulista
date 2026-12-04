<script setup>
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import AccountBar from '../../components/AccountBar.vue';
import FormField from '../../components/FormField.vue';

const page = usePage();
const form = useForm({ email: '', password: '', remember: true });

function submit() {
    form.post('/entrar', { onFinish: () => form.reset('password') });
}
</script>

<template>
    <Head title="Entrar" />
    <main class="mx-auto flex min-h-screen max-w-md flex-col px-4 py-4">
        <AccountBar />
        <div class="flex flex-1 flex-col justify-center py-8">
            <h1 class="text-center text-3xl font-black text-amber-300">Entrar</h1>
            <p class="mt-2 text-center text-emerald-200/80">Com conta, as tuas partidas contam para o ranking.</p>

            <div v-if="page.props.flash?.success" class="mt-6 rounded-lg bg-emerald-500/20 px-4 py-3 text-sm text-emerald-100">
                {{ page.props.flash.success }}
            </div>

            <form class="mt-6 space-y-4 rounded-2xl bg-emerald-900/60 p-6 shadow-xl ring-1 ring-emerald-700" @submit.prevent="submit">
                <FormField v-model="form.email" label="Email" type="email" autocomplete="email" :error="form.errors.email" />
                <FormField v-model="form.password" label="Palavra-passe" type="password" autocomplete="current-password" :error="form.errors.password" />
                <div class="flex items-center justify-between gap-2">
                    <label class="flex items-center gap-2 text-sm text-emerald-100">
                        <input v-model="form.remember" type="checkbox" class="rounded border-emerald-700 bg-emerald-950 text-amber-400" />
                        Manter sessão iniciada
                    </label>
                    <Link href="/recuperar-palavra-passe" class="text-sm text-amber-300 underline">Esqueci-me</Link>
                </div>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-full rounded-lg bg-amber-400 px-4 py-3 font-bold text-amber-950 shadow hover:bg-amber-300 disabled:opacity-50"
                >
                    Entrar
                </button>
            </form>

            <p class="mt-4 text-center text-sm text-emerald-200/80">
                Ainda não tens conta? <Link href="/criar-conta" class="text-amber-300 underline">Criar conta</Link>
                · <Link href="/" class="underline">Jogar como convidado</Link>
            </p>
        </div>
    </main>
</template>
