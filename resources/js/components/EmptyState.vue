<script setup>
/**
 * An empty list: hatched, because the hatch always means "nothing here yet", with a line that says what to do.
 * The slot holds the button that does it. With `error` it reports that loading failed instead, without the hatch.
 */
defineProps({ title: String, message: String, error: Boolean });
</script>

<template>
    <div class="flex flex-col items-center justify-center gap-3 px-4 py-8 text-center" :class="error ? 'notice notice-danger' : 'hatch'" :role="error ? 'alert' : undefined">
        <p :class="error ? 'font-semibold' : 'hatch-label'">{{ title }}</p>
        <p v-if="message" class="max-w-md" :class="error ? '' : 'hatch-label'">{{ message }}</p>
        <div v-if="$slots.default" class="flex flex-wrap justify-center gap-2"><slot /></div>
    </div>
</template>
