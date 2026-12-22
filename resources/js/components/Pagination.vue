<script setup>
import { computed } from 'vue';
import { leftToRight } from '../format';
import { t } from '../kit/i18n';

/**
 * Pager for Laravel's paginated resources. `meta` is the response's meta block:
 * { current_page, last_page, from, to, total, links: [{ url, label, active }] }.
 * Emits `change` with the page number to load.
 */
const props = defineProps({ meta: Object });
const emit = defineEmits(['change']);

// meta.links is [« Previous, 1, 2, …, 9, Next »]; keep the numbered ones and the "…" gaps.
const pages = computed(() => (props.meta?.links ?? []).slice(1, -1));
</script>

<template>
    <div v-if="meta?.total" class="mt-4 flex flex-wrap items-center justify-between gap-3 text-soft">
        <p class="tabular-nums">{{ t('pager.range', { range: leftToRight(`${meta.from}–${meta.to}`), total: meta.total }) }}</p>
        <nav v-if="meta.last_page > 1" class="pieces items-stretch" :aria-label="t('pager.label')">
            <button class="page" :disabled="meta.current_page <= 1" @click="emit('change', meta.current_page - 1)">{{ t('pager.previous') }}</button>
            <template v-for="(link, i) in pages" :key="i">
                <span v-if="!link.url" class="hidden px-1 sm:inline">…</span>
                <button v-else class="page hidden sm:block" :aria-current="link.active ? 'page' : undefined" @click="emit('change', Number(link.label))">{{ link.label }}</button>
            </template>
            <button class="page" :disabled="meta.current_page >= meta.last_page" @click="emit('change', meta.current_page + 1)">{{ t('pager.next') }}</button>
        </nav>
    </div>
</template>

<style scoped>
.page { min-width: 2.25rem; padding: .25rem .7rem; background: var(--paper); color: var(--act); font-weight: 600; }
.page:hover:not(:disabled) { background: color-mix(in srgb, var(--act) 14%, var(--panel)); }
.page:disabled { opacity: .5; }
.page[aria-current] { background: var(--ink); color: var(--paper); }
</style>
