<script setup>
/** A flat surface. Panels that belong together stand side by side with a 4px saw cut (gap-1). The `actions` slot sits next to the title. */
defineProps({ title: String });
</script>

<template>
    <section class="min-w-0 bg-panel p-4 sm:p-5">
        <div v-if="title" class="mb-3 flex min-h-9 flex-wrap items-center justify-between gap-2">
            <h2 class="text-lg font-semibold">{{ title }}</h2>
            <slot name="actions" />
        </div>
        <slot />
    </section>
</template>
