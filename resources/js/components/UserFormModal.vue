<script setup>
import { computed, watch } from 'vue';
import { api } from '../api';
import { isolate } from '../format';
import { t } from '../kit/i18n';
import { codes, label } from '../labels';
import { land } from '../landed';
import { toast } from '../toast';
import { useForm } from '../composables/useForm';
import FormActions from './FormActions.vue';
import FormField from './FormField.vue';
import Modal from './Modal.vue';

/** Create a user, or edit the one given in `user`. `users` is the whole list, to offer the active managers. */
const props = defineProps({ open: Boolean, user: Object, users: Array });
const emit = defineEmits(['close', 'saved']);

const form = useForm({ name: '', email: '', password: '', role: 'rep', manager_id: '' });

const managers = computed(() => (props.users ?? []).filter((u) => u.role === 'manager' && u.is_active && u.id !== props.user?.id));

watch(
    () => props.open,
    (open) => {
        if (!open) return;
        const u = props.user;
        form.reset(u ? { name: u.name, email: u.email, role: u.role, manager_id: u.manager?.id ?? '' } : {});
    },
);

async function save() {
    let saved;
    const ok = await form.submit(async ({ email, password, ...data }) => {
        if (data.role !== 'rep') data.manager_id = null; // only reps have a manager
        if (password) data.password = password; // left empty while editing: keep the current one
        saved = (await (props.user ? api.patch(`/users/${props.user.id}`, data) : api.post('/users', { email, ...data }))).data;
    });
    if (!ok) return;
    land('users', saved.id);
    toast.success(t(props.user ? 'users.updated' : 'users.created', { name: isolate(saved.name) }));
    emit('saved');
    emit('close');
}
</script>

<template>
    <Modal :open="open" :title="user ? t('users.editTitle', { name: isolate(user.name) }) : t('users.new')" @close="emit('close')">
        <form class="space-y-4" autocomplete="off" @submit.prevent="save">
            <FormField :label="t('fields.name')" name="name" :errors="form.errors">
                <input v-model="form.fields.name" class="input" maxlength="255" required />
            </FormField>
            <FormField :label="t('fields.email')" name="email" :errors="form.errors" :hint="user ? t('users.emailHint') : ''">
                <input v-model="form.fields.email" type="email" class="input" :disabled="Boolean(user)" required />
            </FormField>
            <FormField :label="t('fields.password')" name="password" :errors="form.errors" :optional="Boolean(user)" :hint="user ? t('users.passwordKeep') : t('users.passwordRule')">
                <input v-model="form.fields.password" type="password" class="input" minlength="8" autocomplete="new-password" :required="!user" />
            </FormField>
            <FormField :label="t('fields.role')" name="role" :errors="form.errors" :hint="t(`users.roleHints.${form.fields.role}`)">
                <select v-model="form.fields.role" class="input">
                    <option v-for="role in codes('roles')" :key="role" :value="role">{{ label('roles', role) }}</option>
                </select>
            </FormField>
            <FormField v-if="form.fields.role === 'rep'" :label="t('fields.manager')" name="manager_id" :errors="form.errors" optional>
                <select v-model="form.fields.manager_id" class="input">
                    <option value="">{{ t('users.noManager') }}</option>
                    <option v-for="manager in managers" :key="manager.id" :value="manager.id">{{ manager.name }}</option>
                </select>
            </FormField>
            <FormActions :saving="form.saving" @cancel="emit('close')" />
        </form>
    </Modal>
</template>
