<script setup>
/**
 * A status: a word on a tint of its colour, with an edge in the full colour. The word itself is in the normal
 * text colour, so it stays readable in both themes and the meaning never depends on colour alone.
 */
defineProps({ tone: { type: String, default: 'soft' } });

const colours = { soft: 'var(--soft)', act: 'var(--act)', piece: 'var(--p)', warn: 'var(--warn)', danger: 'var(--danger)' };
</script>

<template>
    <span class="badge" :style="{ '--tone': colours[tone] }"><slot /></span>
</template>

<style>
.badge {
    display: inline-block; padding: 0 .5rem; border-inline-start: 4px solid var(--tone); background: color-mix(in srgb, var(--tone) 14%, transparent); color: var(--ink);
    font-size: .875rem; font-weight: 400; line-height: 1.6; white-space: nowrap;
}
</style>
