<script setup>
import { t } from '../kit/i18n';
import { nameOf, setup } from '../setup';
import FormField from './FormField.vue';

/** The inputs for the fields an admin added to clients, contacts or deals. v-model is the form's `custom` object (see customInput()). */
defineProps({ entity: { type: String, required: true }, errors: Object });
const values = defineModel({ type: Object, required: true });

const TYPES = { text: { maxlength: 1000 }, number: { type: 'number', step: 'any' }, date: { type: 'date' } };
</script>

<template>
    <FormField v-for="field in setup.fields[entity]" :key="field.key" :label="nameOf(field)" :name="`custom.${field.key}`" :errors="errors" :optional="!field.required">
        <select v-if="field.type === 'choice'" v-model="values[field.key]" class="input" :required="field.required">
            <option value="">—</option>
            <option v-for="option in field.options" :key="option.key" :value="option.key">{{ nameOf(option) }}</option>
        </select>
        <select v-else-if="field.type === 'yes_no'" v-model="values[field.key]" class="input" :required="field.required">
            <option value="">—</option>
            <option :value="true">{{ t('common.yes') }}</option>
            <option :value="false">{{ t('common.no') }}</option>
        </select>
        <input v-else v-model="values[field.key]" v-bind="TYPES[field.type]" class="input" :required="field.required" />
    </FormField>
</template>
