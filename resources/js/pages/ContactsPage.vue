<script setup>
import { ref } from 'vue';
import { api } from '../api';
import { isolate } from '../format';
import { t } from '../kit/i18n';
import { isLanded } from '../landed';
import { toast } from '../toast';
import { useList } from '../composables/useList';
import { useNewForm } from '../composables/useNewForm';
import ConfirmDialog from '../components/ConfirmDialog.vue';
import ContactName from '../components/ContactName.vue';
import ContactFormModal from '../components/ContactFormModal.vue';
import ListTable from '../components/ListTable.vue';
import PageHeader from '../components/PageHeader.vue';
import Panel from '../components/Panel.vue';
import SearchInput from '../components/SearchInput.vue';

const search = ref('');
const list = useList('/contacts', () => ({ search: search.value }));

const creating = useNewForm();
const editing = ref(null);
const deleting = ref(null);

function deleted() {
    toast.success(t('contacts.deleted', { name: isolate(deleting.value.name) }));
    list.load();
}
</script>

<template>
    <PageHeader :title="t('nav.contacts')" :subtitle="t('contacts.subtitle')">
        <button class="btn" @click="creating = true">{{ t('contacts.new') }}</button>
    </PageHeader>

    <Panel>
        <div class="mb-4">
            <SearchInput v-model="search" :placeholder="t('contacts.search')" :aria-label="t('contacts.searchLabel')" class="max-w-sm" />
        </div>

        <ListTable :list="list" :columns="6" what="contacts" :filtered="Boolean(search)">
            <template #head>
                <th>{{ t('fields.name') }}</th>
                <th>{{ t('fields.jobTitle') }}</th>
                <th>{{ t('fields.company') }}</th>
                <th>{{ t('fields.email') }}</th>
                <th>{{ t('fields.phone') }}</th>
                <th><span class="sr-only">{{ t('common.actions') }}</span></th>
            </template>
            <template #empty><button class="btn" @click="creating = true">{{ t('contacts.new') }}</button></template>

            <tr v-for="contact in list.rows" :key="contact.id" :class="{ land: isLanded('contacts', contact.id) }">
                <td><ContactName :contact="contact" /></td>
                <td class="text-soft"><bdi>{{ contact.job_title || '—' }}</bdi></td>
                <td><RouterLink :to="`/companies/${contact.company.id}`" class="link"><bdi>{{ contact.company.name }}</bdi></RouterLink></td>
                <td><a v-if="contact.email" :href="`mailto:${contact.email}`" class="quiet-link"><bdi>{{ contact.email }}</bdi></a><template v-else>—</template></td>
                <td><a v-if="contact.phone" :href="`tel:${contact.phone}`" class="quiet-link"><bdi dir="ltr">{{ contact.phone }}</bdi></a><template v-else>—</template></td>
                <td class="text-end">
                    <button class="row-action" @click="editing = contact">{{ t('common.edit') }}</button>
                    <button class="row-action-danger" @click="deleting = contact">{{ t('common.delete') }}</button>
                </td>
            </tr>
        </ListTable>
    </Panel>

    <ContactFormModal :open="creating || Boolean(editing)" :contact="editing" @close="((creating = false), (editing = null))" @saved="list.load" />
    <ConfirmDialog
        :open="Boolean(deleting)"
        :title="t('contacts.deleteTitle')"
        :message="deleting ? t('contacts.deleteText', { name: isolate(deleting.name) }) : ''"
        :action="() => api.del(`/contacts/${deleting.id}`)"
        @close="deleting = null"
        @done="deleted"
    />
</template>
