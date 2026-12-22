<script setup>
import { ref } from 'vue';
import { api } from '../api';
import { auth } from '../auth';
import { isolate } from '../format';
import { t } from '../kit/i18n';
import { isLanded, land } from '../landed';
import { toast } from '../toast';
import { useNewForm } from '../composables/useNewForm';
import { useResource } from '../composables/useResource';
import Badge from '../components/Badge.vue';
import ConfirmDialog from '../components/ConfirmDialog.vue';
import LoadError from '../components/LoadError.vue';
import PageHeader from '../components/PageHeader.vue';
import Panel from '../components/Panel.vue';
import Skeleton from '../components/Skeleton.vue';
import StatusBadge from '../components/StatusBadge.vue';
import UserFormModal from '../components/UserFormModal.vue';

const users = useResource(() => '/users');

const creating = useNewForm();
const editing = ref(null);
const deactivating = ref(null);
const deleting = ref(null);

const setActive = (user, active) => api.patch(`/users/${user.id}`, { is_active: active });

function activeChanged(user, active) {
    land('users', user.id);
    toast.success(t(active ? 'users.activated' : 'users.deactivated', { name: isolate(user.name) }));
    users.load();
}

function deleted() {
    toast.success(t('users.deleted', { name: isolate(deleting.value.name) }));
    users.load();
}

async function activate(user) {
    try {
        await setActive(user, true);
        activeChanged(user, true);
    } catch (e) {
        toast.error(e.message);
    }
}
</script>

<template>
    <PageHeader :title="t('nav.users')" :subtitle="t('users.subtitle')">
        <button class="btn" @click="creating = true">{{ t('users.new') }}</button>
    </PageHeader>

    <Panel>
        <LoadError v-if="users.error" :error="users.error" what="users" @retry="users.load" />
        <div v-else class="table-scroll">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>{{ t('fields.name') }}</th>
                        <th>{{ t('fields.email') }}</th>
                        <th>{{ t('fields.role') }}</th>
                        <th>{{ t('fields.manager') }}</th>
                        <th>{{ t('fields.status') }}</th>
                        <th><span class="sr-only">{{ t('common.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    <template v-if="!users.data">
                        <tr v-for="row in 5" :key="row">
                            <td v-for="column in 6" :key="column"><Skeleton class="h-5 w-full min-w-12" /></td>
                        </tr>
                    </template>
                    <tr v-for="user in users.data" v-else :key="user.id" :class="{ land: isLanded('users', user.id) }">
                        <td class="font-semibold"><bdi>{{ user.name }}</bdi> <span v-if="user.id === auth.user?.id" class="font-normal text-soft">{{ t('users.you') }}</span></td>
                        <td class="text-soft"><bdi>{{ user.email }}</bdi></td>
                        <td><StatusBadge of="roles" :value="user.role" /></td>
                        <td class="text-soft"><bdi>{{ user.manager?.name ?? '—' }}</bdi></td>
                        <td><Badge :tone="user.is_active ? 'act' : 'soft'">{{ user.is_active ? t('users.active') : t('users.inactive') }}</Badge></td>
                        <td class="text-end">
                            <button class="row-action" @click="editing = user">{{ t('common.edit') }}</button>
                            <!-- Nobody can lock themselves out, so there is no button on your own row. -->
                            <button v-if="user.is_active && user.id !== auth.user?.id" class="row-action-danger" @click="deactivating = user">{{ t('users.deactivate') }}</button>
                            <button v-else-if="!user.is_active" class="row-action" @click="activate(user)">{{ t('users.activate') }}</button>
                            <button v-if="user.id !== auth.user?.id" class="row-action-danger" @click="deleting = user">{{ t('common.delete') }}</button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </Panel>

    <UserFormModal :open="creating || Boolean(editing)" :user="editing" :users="users.data" @close="((creating = false), (editing = null))" @saved="users.load" />
    <ConfirmDialog
        :open="Boolean(deactivating)"
        :title="t('users.deactivateTitle')"
        :message="deactivating ? t('users.deactivateText', { name: isolate(deactivating.name) }) : ''"
        :confirm-label="t('users.deactivate')"
        :action="() => setActive(deactivating, false)"
        @close="deactivating = null"
        @done="activeChanged(deactivating, false)"
    />
    <ConfirmDialog
        :open="Boolean(deleting)"
        :title="t('users.deleteTitle')"
        :message="deleting ? t('users.deleteText', { name: isolate(deleting.name) }) : ''"
        :action="() => api.del(`/users/${deleting.id}`)"
        @close="deleting = null"
        @done="deleted"
    />
</template>
