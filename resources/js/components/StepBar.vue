<script setup>
/**
 * Progress as one bar cut into steps: reached steps are solid, the rest is hatched because it is what remains.
 * `steps` = [{ key, label, reached, current, title? }]. A step with a `title` is a button that emits `choose`; the rest is plain text.
 */
defineProps({ steps: { type: Array, required: true }, label: String, disabled: Boolean, over: Boolean }); // `over`: ended without success
defineEmits(['choose']);
</script>

<template>
    <ol class="pieces" :aria-label="label">
        <li v-for="step in steps" :key="step.key" :aria-current="step.current ? 'step' : undefined" class="flex-1">
            <component :is="step.title ? 'button' : 'div'" :type="step.title ? 'button' : undefined" :disabled="step.title ? disabled : undefined" :title="step.title" class="group block w-full text-start" @click="step.title && $emit('choose', step.key)">
                <span class="block h-5 transition-colors" :class="[step.reached ? (over ? 'bg-soft' : 'bg-piece') : 'hatch', step.title ? 'group-hover:bg-act' : '']"></span>
                <span class="mt-1 block truncate text-sm sm:text-base" :class="step.current ? 'font-semibold' : 'text-soft'">{{ step.label }}</span>
            </component>
        </li>
    </ol>
</template>
