<script setup>
import { computed, ref, watch } from 'vue';
import { api } from '../api';
import { downloadCsv } from '../csv';
import { t } from '../kit/i18n';
import { toast } from '../toast';
import FormActions from './FormActions.vue';
import Modal from './Modal.vue';

/** Clients from a CSV file: choose it, look at what the server makes of each line, then save. */
const props = defineProps({ open: Boolean });
const emit = defineEmits(['close', 'saved']);

const csv = ref('');
const rows = ref(null); // the preview: [{ line, data, problem }]
const busy = ref(false);
const error = ref('');

const good = computed(() => rows.value.filter((row) => !row.problem).length);

watch(
    () => props.open,
    () => {
        rows.value = null;
        error.value = '';
    },
);

async function choose(event) {
    const file = event.target.files[0];
    event.target.value = ''; // so choosing the same file again, after a correction, counts as a change
    if (!file) return;
    csv.value = await readText(file);
    await attempt(async () => (rows.value = (await api.post('/companies/import/preview', { csv: csv.value })).data));
}

/** UTF-8, or else the Arabic code page of Windows: what Excel saves depends on the menu entry chosen. */
async function readText(file) {
    const bytes = await file.arrayBuffer();
    try {
        return new TextDecoder('utf-8', { fatal: true }).decode(bytes);
    } catch {
        return new TextDecoder('windows-1256').decode(bytes);
    }
}

async function save() {
    await attempt(async () => {
        const { added } = (await api.post('/companies/import', { csv: csv.value })).data;
        toast.success(t('import.saved', { n: added }));
        emit('saved');
        emit('close');
    });
}

async function attempt(action) {
    busy.value = true;
    error.value = '';
    try {
        await action();
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}

/** An empty file with the right columns. */
const template = () => downloadCsv(t('nav.companies'), ['name', 'industry', 'city', 'email', 'phone', 'website', 'notes'].map((field) => t(`fields.${field}`)), []);
</script>

<template>
    <Modal :open="open" :title="t('import.title')" wide @close="emit('close')">
        <p class="mb-3 text-soft">{{ t('import.hint') }}</p>
        <div class="flex flex-wrap items-center gap-3">
            <label class="btn-secondary cursor-pointer focus-within:outline-2">
                {{ t(rows ? 'import.another' : 'import.choose') }}
                <input type="file" accept=".csv,text/csv" class="sr-only" :disabled="busy" @change="choose" />
            </label>
            <button type="button" class="link" @click="template">{{ t('import.template') }}</button>
        </div>
        <p v-if="error" class="notice notice-danger mt-4" role="alert">{{ error }}</p>

        <form v-if="rows" class="mt-4" @submit.prevent="save">
            <p class="mb-2 font-semibold" role="status">{{ t('import.result', { good: t('import.good', { n: good }), bad: t('import.bad', { n: rows.length - good }) }) }}</p>
            <div class="table-scroll max-h-[45vh] overflow-y-auto">
                <table class="data-table">
                    <thead><tr><th class="num">{{ t('import.line') }}</th><th>{{ t('fields.name') }}</th><th>{{ t('fields.city') }}</th><th>{{ t('fields.status') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="row in rows" :key="row.line">
                            <td class="num text-soft">{{ row.line }}</td>
                            <td><bdi>{{ row.data.name || '—' }}</bdi></td>
                            <td class="text-soft"><bdi>{{ row.data.city || '—' }}</bdi></td>
                            <td class="whitespace-normal!" :class="row.problem ? 'text-danger' : ''">{{ row.problem ?? t('import.new') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <FormActions v-if="good" :saving="busy" :label="t('import.save', { n: good })" @cancel="emit('close')" />
        </form>
    </Modal>
</template>
