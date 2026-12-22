<script setup>
import { computed } from 'vue';
import { customText } from '../customFields';
import { nameOf, setup } from '../setup';

/** A contact in a table: the name, and under it whatever was filled in of the custom fields. */
const props = defineProps({ contact: { type: Object, required: true } });

const details = computed(() =>
    setup.fields.contact.map((field) => ({ key: field.key, name: nameOf(field), text: customText(field, props.contact.custom[field.key]) })).filter(({ text }) => text),
);
</script>

<template>
    <bdi class="font-semibold">{{ contact.name }}</bdi>
    <slot />
    <span v-for="detail in details" :key="detail.key" class="block text-sm text-soft">{{ detail.name }}: <bdi>{{ detail.text }}</bdi></span>
</template>
