<script setup>
import { t } from '../kit/i18n';
import Panel from './Panel.vue';
import Skeleton from './Skeleton.vue';
</script>

<template>
    <!-- Loading state shared by the deal, company and quote pages: a title and two columns of panels. -->
    <div role="status" :aria-label="t('common.loading')">
        <Skeleton class="mb-2 h-4 w-32" />
        <Skeleton class="mb-6 h-8 w-64 max-w-full" />
        <div class="grid items-start gap-1 lg:grid-cols-3">
            <div class="space-y-1 lg:col-span-2">
                <Panel><Skeleton class="h-40 w-full" /></Panel>
                <Panel><Skeleton class="h-32 w-full" /></Panel>
            </div>
            <Panel><Skeleton class="h-48 w-full" /></Panel>
        </div>
    </div>
</template>
