<script setup>
import { api, query } from '../api';
import { t } from '../kit/i18n';
import RecordPicker from '../kit/RecordPicker.vue';

/** The company field of forms that are not opened from a company's own page. Offers the companies you can see. */
const model = defineModel({ type: [Number, String] });

async function find(term) {
    const { data } = await api.get(`/companies${query({ search: term })}`);
    return data.map((company) => ({ value: company.id, label: company.name, hint: company.city }));
}
</script>

<template>
    <RecordPicker v-model="model" :search="find" :placeholder="t('companies.choose')" />
</template>
