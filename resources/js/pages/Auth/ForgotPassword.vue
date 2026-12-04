<script setup>
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import AccountBar from '../../components/AccountBar.vue';
import FormField from '../../components/FormField.vue';

const page = usePage();
const form = useForm({ email: '' });

function submit() {
    form.post('/recuperar-palavra-passe', { preserveScroll: true });
}
</script>

<template>
    <Head title="Recuperar palavra-passe" />
    <main class="mx-auto flex min-h-screen max-w-md flex-col px-4 py-4">
        <AccountBar />
        <div class="flex flex-1 flex-col justify-center py-8">
            <h1 class="text-center text-3xl font-black text-amber-300">Esqueceste-te?</h1>
            <p class="mt-2 text-center text-emerald-200/80">Escreve o email da conta e enviamos um link para escolheres uma nova palavra-passe.</p>

            <div v-if="page.props.flash?.success" class="mt-6 rounded-lg bg-emerald-500/20 px-4 py-3 text-sm text-emerald-100">
                {{ page.props.flash.success }}
            </div>
            <div v-if="page.props.flash?.error" class="mt-6 rounded-lg bg-red-500/20 px-4 py-3 text-sm text-red-100">
                {{ page.props.flash.error }}
            </div>

            <form class="mt-6 space-y-4 rounded-2xl bg-emerald-900/60 p-6 shadow-xl ring-1 ring-emerald-700" @submit.prevent="submit">
                <FormField v-model="form.email" label="Email" type="email" autocomplete="email" :error="form.errors.email" />
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-full rounded-lg bg-amber-400 px-4 py-3 font-bold text-amber-950 shadow hover:bg-amber-300 disabled:opacity-50"
                >
                    Enviar link
                </button>
            </form>

            <p class="mt-4 text-center text-sm text-emerald-200/80">
                Lembraste-te? <Link href="/entrar" class="text-amber-300 underline">Entrar</Link>
            </p>
        </div>
    </main>
</template>
