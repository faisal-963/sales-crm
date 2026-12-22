<script setup>
import { customText } from '../customFields';
import { nameOf, setup } from '../setup';
import Fact from './Fact.vue';

/** The custom fields of a record as label/value pairs, inside a <dl>. */
defineProps({ entity: { type: String, required: true }, record: { type: Object, required: true } });
</script>

<template>
    <Fact v-for="field in setup.fields[entity]" :key="field.key" :label="nameOf(field)" :value="customText(field, record.custom[field.key])" />
</template>
