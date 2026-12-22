<script>
// Shared by every Modal instance: the dialogs that are open, newest last. Esc only closes the newest.
const openModals = [];
</script>

<script setup>
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { t } from '../kit/i18n';

/**
 * Dialog rendered at the end of <body> (Teleport), so no parent's overflow or z-index can clip it.
 * Closes on Esc or a click on the dark overlay. It focuses its first field when it opens
 * and gives the focus back to the button that opened it when it closes.
 */
const props = defineProps({
    open: Boolean,
    title: String,
    wide: Boolean,
});
const emit = defineEmits(['close']);
const body = ref(null);
const id = Symbol('modal');
let openedFrom = null;

function onKeydown(event) {
    if (document.querySelector('dialog[open]')) return; // the quick finder is on top: Esc is for it
    if (event.key === 'Escape' && openModals.at(-1) === id) emit('close');
}

function show() {
    openedFrom = document.activeElement;
    openModals.push(id);
    document.addEventListener('keydown', onKeydown);
    updateBackground();
}

function hide() {
    const index = openModals.indexOf(id);
    if (index === -1) return;
    openModals.splice(index, 1);
    document.removeEventListener('keydown', onKeydown);
    updateBackground();
    openedFrom?.focus();
}

// `inert` makes the page behind the dialog unreachable for Tab and screen readers.
function updateBackground() {
    document.getElementById('app').inert = openModals.length > 0;
}

watch(
    () => props.open,
    async (open) => {
        if (!open) return hide();
        show();
        await nextTick();
        body.value?.querySelector('input:not([disabled]), select:not([disabled]), textarea, button')?.focus();
    },
    { immediate: true },
);

onBeforeUnmount(hide);
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-from-class="opacity-0"
            leave-to-class="opacity-0"
            enter-active-class="transition-opacity duration-150"
            leave-active-class="transition-opacity duration-150"
        >
            <div v-if="open" class="overlay fixed inset-0 z-40 flex overflow-y-auto p-4" @mousedown.self="emit('close')">
                <!-- m-auto centres the panel but, unlike items-center, keeps the top reachable when it is taller than the screen -->
                <div role="dialog" aria-modal="true" :aria-label="title" class="m-auto w-full rounded-xl border-t-4 border-piece bg-panel" :class="wide ? 'max-w-2xl' : 'max-w-lg'">
                    <header class="flex items-center justify-between gap-4 px-5 pt-4">
                        <h2 class="text-xl font-bold">{{ title }}</h2>
                        <button type="button" class="px-2 py-1 text-2xl leading-none text-soft hover:text-ink" :aria-label="t('common.close')" @click="emit('close')">
                            &times;
                        </button>
                    </header>
                    <div ref="body" class="p-5">
                        <slot />
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
