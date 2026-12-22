<script setup>
/** The slot holds the page's main action, at the end of the line. */
defineProps({ title: String, subtitle: String });
</script>

<template>
    <header class="mb-5 flex flex-wrap items-end justify-between gap-x-4 gap-y-3">
        <div class="min-w-0">
            <h1 class="text-2xl leading-snug font-bold sm:text-3xl sm:leading-snug"><bdi>{{ title }}</bdi></h1>
            <p v-if="subtitle" class="text-soft">{{ subtitle }}</p>
        </div>
        <slot />
    </header>
</template>
