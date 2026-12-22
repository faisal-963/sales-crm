<script setup>
import { onMounted, reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api } from '../api';
import { auth } from '../auth';
import BrandMark from '../kit/BrandMark.vue';
import { t } from '../kit/i18n';
import PrefsSwitch from '../kit/PrefsSwitch.vue';
import FormField from '../components/FormField.vue';

const router = useRouter();
const route = useRoute();
const form = reactive({ email: '', password: '' });
const error = ref('');
const loading = ref(false);
const emailInput = ref(null);

// Demo accounts created by the database seeder, all with the password "password". Their texts are under "login" in the messages.
const demoAccounts = ['admin', 'manager', 'rep', 'rep2'];

function useDemo(account) {
    form.email = `${account}@example.com`;
    form.password = 'password';
    submit();
}

async function submit() {
    loading.value = true;
    error.value = '';
    try {
        const { token } = await api.post('/login', form);
        auth.setToken(token);
        auth.user = (await api.get('/me')).data;
        // Back to the page the visitor first asked for, if the guard sent them here (see router.js).
        router.push(route.query.redirect ?? '/');
    } catch (e) {
        error.value = e.message;
    } finally {
        loading.value = false;
    }
}

onMounted(() => emailInput.value.focus());
</script>

<template>
    <main class="grid min-h-screen gap-1 lg:grid-cols-[2fr_3fr]">
        <!-- The left piece: what this is. On a phone it is only the name. -->
        <section class="flex flex-col justify-between gap-8 bg-piece p-6 text-on-piece sm:p-10">
            <div class="flex items-center gap-3">
                <BrandMark class="h-10" />
                <h1 class="text-2xl font-bold">{{ t('app.name') }}</h1>
            </div>
            <p class="hidden max-w-md text-3xl leading-relaxed font-bold text-balance lg:block">{{ t('app.about') }}</p>
            <div class="pieces hidden h-5 lg:flex" aria-hidden="true">
                <span class="cut flex-[5] bg-on-piece"></span><span class="cut flex-[3] bg-on-piece"></span><span class="hatch flex-[2]" style="--h: var(--on-p)"></span>
            </div>
        </section>

        <section class="flex flex-col gap-8 bg-panel p-6 sm:p-10">
            <div class="ms-auto w-44"><PrefsSwitch /></div>

            <form class="m-auto w-full max-w-md" @submit.prevent="submit">
                <h2 class="text-2xl font-bold">{{ t('titles.login') }}</h2>
                <p class="mb-6 text-soft">{{ t('login.hint') }}</p>

                <div class="space-y-4">
                    <FormField :label="t('fields.email')">
                        <input ref="emailInput" v-model="form.email" type="email" required autocomplete="username" class="input" />
                    </FormField>
                    <FormField :label="t('fields.password')">
                        <input v-model="form.password" type="password" required autocomplete="current-password" class="input" />
                    </FormField>
                    <p v-if="error" class="notice notice-danger" role="alert">{{ error }}</p>
                    <button :disabled="loading" class="btn w-full">{{ loading ? t('login.submitting') : t('login.submit') }}</button>
                </div>

                <h3 class="mt-8 mb-2 font-semibold">{{ t('login.demo') }}</h3>
                <div class="grid gap-1 sm:grid-cols-2">
                    <button
                        v-for="account in demoAccounts"
                        :key="account"
                        type="button"
                        :disabled="loading"
                        class="border-s-4 border-line bg-paper px-3 py-2 text-start transition-colors hover:border-piece disabled:opacity-50"
                        @click="useDemo(account)"
                    >
                        <span class="block font-semibold">{{ t(`login.roles.${account}`) }}</span>
                        <span class="block text-sm text-soft">{{ t(`login.notes.${account}`) }}</span>
                    </button>
                </div>
            </form>
        </section>
    </main>
</template>
