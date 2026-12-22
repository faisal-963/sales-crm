<script setup>
import { nextTick, ref } from 'vue';
import { isolate } from '../../format';
import { t } from '../../kit/i18n';
import { nameOf } from '../../setup';
import { toast } from '../../toast';
import ConfirmDialog from '../ConfirmDialog.vue';
import FormField from '../FormField.vue';

/**
 * An ordered list the admin edits: stages, types or fields. Arrows change the order (they work by touch and keyboard too).
 * Deleting something in use asks what its records should get instead.
 *
 * `items` need id, key and name; `fixed` ones cannot be deleted, `pinned` ones cannot be moved either.
 * `usage(item)` is the number of records that use it. `note` slot: what to show next to the name.
 */
const props = defineProps({
    kind: { type: String, required: true }, // 'stages', 'choices' or 'fields'
    items: { type: Array, required: true },
    usage: { type: Function, required: true },
    admin: { type: Object, required: true }, // from useSetupAdmin()
});
const emit = defineEmits(['edit']);

const list = ref(null);
const busy = ref(false);
const deleting = ref(null);
const moveTo = ref('');

const others = () => props.items.filter((item) => item !== deleting.value && !item.pinned);
const needsTarget = () => props.kind !== 'fields' && props.usage(deleting.value) > 0;
const movable = () => props.items.filter((item) => !item.pinned);

async function move(item, step) {
    const ids = movable().map(({ id }) => id);
    const index = ids.indexOf(item.id);
    [ids[index], ids[index + step]] = [ids[index + step], ids[index]];
    busy.value = true;
    try {
        await props.admin.reorder(props.kind, ids);
    } catch (e) {
        toast.error(e.message);
    }
    busy.value = false;
    // Stay on the same arrow of the same item, or on its other one at the end of the list.
    await nextTick();
    const buttons = [...list.value.querySelectorAll(`[data-item="${item.id}"] [data-step]`)];
    (buttons.find((button) => Number(button.dataset.step) === step && !button.disabled) ?? buttons.find((button) => !button.disabled))?.focus();
}

function askDelete(item) {
    deleting.value = item;
    moveTo.value = others()[0]?.key ?? '';
}

function deleted() {
    toast.success(t('setup.deleted', { name: isolate(nameOf(deleting.value)) }));
}

const message = (item) =>
    props.kind === 'fields'
        ? t(props.usage(item) ? 'setup.deleteFieldUsed' : 'setup.deleteText', { name: isolate(nameOf(item)), n: props.usage(item) })
        : t(props.usage(item) ? 'setup.deleteUsed' : 'setup.deleteText', { name: isolate(nameOf(item)), n: props.usage(item) });
</script>

<template>
    <ul ref="list" class="divide-y divide-line">
        <li v-for="item in items" :key="item.id" :data-item="item.id" class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2">
            <span class="flex shrink-0 gap-0.5" :class="{ invisible: item.pinned }">
                <button
                    v-for="[step, name, path] in [[-1, 'setup.up', 'M5 12l5-5 5 5'], [1, 'setup.down', 'M5 8l5 5 5-5']]"
                    :key="step"
                    type="button"
                    class="arrow"
                    :data-step="step"
                    :disabled="busy || (step < 0 ? item === movable()[0] : item === movable().at(-1))"
                    :aria-label="t(name, { name: isolate(nameOf(item)) })"
                    @click="move(item, step)"
                >
                    <svg viewBox="0 0 20 20" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path :d="path" /></svg>
                </button>
            </span>
            <span class="min-w-32 flex-1">
                <bdi class="font-semibold">{{ nameOf(item) }}</bdi>
                <span class="block text-sm text-soft"><slot name="note" :item="item" /></span>
            </span>
            <span class="flex gap-1">
                <button type="button" class="row-action" :aria-label="`${t('common.edit')}: ${nameOf(item)}`" @click="emit('edit', item)">{{ t('common.edit') }}</button>
                <button v-if="!item.fixed" type="button" class="row-action-danger" :aria-label="`${t('common.delete')}: ${nameOf(item)}`" @click="askDelete(item)">{{ t('common.delete') }}</button>
            </span>
        </li>
    </ul>

    <ConfirmDialog
        :open="Boolean(deleting)"
        :title="t('setup.deleteTitle')"
        :message="deleting ? message(deleting) : ''"
        :action="() => admin.remove(kind, deleting.id, needsTarget() ? moveTo : null)"
        @close="deleting = null"
        @done="deleted"
    >
        <FormField v-if="deleting && needsTarget()" :label="t('setup.moveTo')" class="mt-4">
            <select v-model="moveTo" class="input">
                <option v-for="item in others()" :key="item.key" :value="item.key">{{ nameOf(item) }}</option>
            </select>
        </FormField>
    </ConfirmDialog>
</template>

<style scoped>
.arrow { display: grid; place-items: center; width: 2rem; height: 2rem; color: var(--soft); }
.arrow:hover:not(:disabled) { color: var(--act); background: var(--paper); }
.arrow:disabled { opacity: .3; }
</style>
