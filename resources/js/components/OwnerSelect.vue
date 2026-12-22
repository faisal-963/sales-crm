<script setup>
import { computed } from 'vue';
import { useAssignableUsers } from '../composables/useAssignableUsers';

/**
 * Dropdown of the people you may assign as owner. With `placeholder` ("All owners") it is a filter.
 * `current` keeps the present owner in the list even when they are not assignable any more.
 */
const props = defineProps({ placeholder: String, current: Object });
const model = defineModel({ type: [Number, String] });
const users = useAssignableUsers();

const options = computed(() => {
    const missing = props.current && !users.value.some((user) => user.id === props.current.id);
    return missing ? [props.current, ...users.value] : users.value;
});
</script>

<template>
    <select v-model="model" class="input" :aria-label="placeholder">
        <option v-if="placeholder" value="">{{ placeholder }}</option>
        <option v-for="user in options" :key="user.id" :value="user.id">{{ user.name }}</option>
    </select>
</template>
