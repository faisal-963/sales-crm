<script setup>
/** One label/value pair of a facts panel (inside a <dl>). Shows a dash when the value is empty. */
defineProps({ label: String, value: [String, Number] });
</script>

<template>
    <div class="min-w-0">
        <dt class="text-sm text-soft">{{ label }}</dt>
        <dd class="wrap-break-word"><slot><bdi>{{ value || '—' }}</bdi></slot></dd>
    </div>
</template>
