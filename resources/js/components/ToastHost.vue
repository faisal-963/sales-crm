<script setup>
import { t } from '../kit/i18n';
import { dismiss, toasts } from '../toast';
</script>

<template>
    <Teleport to="body">
        <div class="pointer-events-none fixed end-4 bottom-4 z-50 flex w-[calc(100%-2rem)] max-w-sm flex-col items-end gap-1" aria-live="polite">
            <TransitionGroup
                enter-from-class="translate-y-3 opacity-0"
                leave-to-class="opacity-0"
                enter-active-class="transition duration-200"
                leave-active-class="transition duration-200"
            >
                <div v-for="item in toasts" :key="item.id" class="toast pointer-events-auto" :class="item.type" :role="item.type === 'error' ? 'alert' : 'status'">
                    <p class="flex-1">{{ item.message }}</p>
                    <button type="button" class="px-1 text-xl leading-none opacity-70 hover:opacity-100" :aria-label="t('common.dismiss')" @click="dismiss(item.id)">&times;</button>
                </div>
            </TransitionGroup>
        </div>
    </Teleport>
</template>

<style scoped>
.toast { display: flex; align-items: center; gap: .75rem; padding: .6rem .9rem; background: var(--ink); color: var(--paper); border-inline-start: 5px solid var(--p); }
.toast.error { background: var(--danger); color: var(--on-danger); border-color: var(--ink); }
</style>
