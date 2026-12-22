<script setup>
import { auth } from '../auth';
import { isolate } from '../format';
import { t } from '../kit/i18n';
import { label } from '../labels';
</script>

<template>
    <div class="hatch grid min-h-[60vh] place-items-center p-6">
        <div class="max-w-md border-t-4 border-piece bg-panel p-6 text-center">
            <h1 class="text-xl font-bold">{{ t('forbidden.title') }}</h1>
            <p class="mt-2 mb-6 text-soft">{{ t('forbidden.text', { name: isolate(auth.user.name), role: label('roles', auth.user.role) }) }}</p>
            <RouterLink to="/" class="btn">{{ t('forbidden.back') }}</RouterLink>
        </div>
    </div>
</template>
