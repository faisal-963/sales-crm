<script setup>
import { ref } from 'vue';
import { isolate } from '../../format';
import { t } from '../../kit/i18n';
import { nameOf } from '../../setup';
import { toast } from '../../toast';
import Badge from '../Badge.vue';
import ConfirmDialog from '../ConfirmDialog.vue';
import Panel from '../Panel.vue';

/** Ready-made setups for different lines of work. */
defineProps({ admin: { type: Object, required: true } });

const choosing = ref(null);
const names = (items) => items.map((name) => nameOf({ name })).join(t('common.comma'));
</script>

<template>
    <p class="mb-4 text-soft">{{ t('setup.templatesHint') }}</p>
    <div class="grid gap-1 sm:grid-cols-2 xl:grid-cols-3">
        <Panel v-for="template in admin.data.templates" :key="template.key" class="flex flex-col">
            <h2 class="flex flex-wrap items-center gap-2 text-lg font-semibold">{{ nameOf(template) }} <Badge v-if="template.active" tone="act">{{ t('setup.active') }}</Badge></h2>
            <p class="text-soft">{{ nameOf({ name: template.about }) }}</p>
            <dl class="my-3 flex-1 space-y-2">
                <div>
                    <dt class="text-sm text-soft">{{ t('setup.tabs.stages') }}</dt>
                    <dd>{{ names(template.stages) }}</dd>
                </div>
                <div v-if="template.fields.length">
                    <dt class="text-sm text-soft">{{ t('setup.tabs.fields') }}</dt>
                    <dd>{{ names(template.fields) }}</dd>
                </div>
            </dl>
            <div><button type="button" class="btn-secondary btn-small" :aria-label="`${t('setup.use')}: ${nameOf(template)}`" @click="choosing = template">{{ t('setup.use') }}</button></div>
        </Panel>
    </div>

    <ConfirmDialog
        :open="Boolean(choosing)"
        :title="choosing ? t('setup.useTitle', { name: isolate(nameOf(choosing)) }) : ''"
        :message="t('setup.useText')"
        :confirm-label="t('setup.use')"
        :danger="false"
        :action="() => admin.useTemplate(choosing.key)"
        @close="choosing = null"
        @done="toast.success(t('setup.used', { name: isolate(nameOf(choosing)) }))"
    />
</template>
