<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { api } from '../api';
import { auth } from '../auth';
import { isolate, money } from '../format';
import { t } from '../kit/i18n';
import { codes, label } from '../labels';
import { isLanded } from '../landed';
import { toast } from '../toast';
import { useList } from '../composables/useList';
import { useNewForm } from '../composables/useNewForm';
import CompanyFormModal from '../components/CompanyFormModal.vue';
import CompanyImportModal from '../components/CompanyImportModal.vue';
import ConfirmDialog from '../components/ConfirmDialog.vue';
import ListTable from '../components/ListTable.vue';
import OwnerSelect from '../components/OwnerSelect.vue';
import PageHeader from '../components/PageHeader.vue';
import Panel from '../components/Panel.vue';
import SearchInput from '../components/SearchInput.vue';
import StatusBadge from '../components/StatusBadge.vue';

const router = useRouter();

const search = ref('');
const type = ref('');
const ownerId = ref('');
const list = useList('/companies', () => ({ search: search.value, type: type.value, owner_id: ownerId.value }));

const creating = useNewForm();
const importing = ref(false);
const editing = ref(null);
const deleting = ref(null);

function deleted() {
    toast.success(t('companies.deleted', { name: isolate(deleting.value.name) }));
    list.load();
}
</script>

<template>
    <PageHeader :title="t('nav.companies')" :subtitle="auth.leadsTeam ? t('companies.subtitleLead') : t('companies.subtitle')">
        <div class="flex flex-wrap gap-2">
            <button class="btn-secondary" @click="importing = true">{{ t('import.title') }}</button>
            <button class="btn" @click="creating = true">{{ t('companies.new') }}</button>
        </div>
    </PageHeader>

    <Panel>
        <div class="mb-4 flex flex-wrap gap-2">
            <SearchInput v-model="search" :placeholder="t('companies.search')" :aria-label="t('companies.searchLabel')" class="max-w-xs" />
            <select v-model="type" class="input max-w-40" :aria-label="t('fields.type')">
                <option value="">{{ t('companies.allTypes') }}</option>
                <option v-for="code in codes('companyTypes')" :key="code" :value="code">{{ label('companyTypes', code) }}</option>
            </select>
            <OwnerSelect v-if="auth.leadsTeam" v-model="ownerId" :placeholder="t('deals.allOwners')" class="max-w-52" />
        </div>

        <ListTable :list="list" :columns="8" what="companies" :filtered="Boolean(search || type || ownerId)">
            <template #head>
                <th>{{ t('fields.name') }}</th>
                <th>{{ t('fields.type') }}</th>
                <th>{{ t('fields.city') }}</th>
                <th>{{ t('fields.owner') }}</th>
                <th class="num">{{ t('nav.contacts') }}</th>
                <th class="num">{{ t('companies.openDeals') }}</th>
                <th class="num">{{ t('companies.openValue') }}</th>
                <th><span class="sr-only">{{ t('common.actions') }}</span></th>
            </template>
            <template #empty><button class="btn" @click="creating = true">{{ t('companies.new') }}</button></template>

            <tr v-for="company in list.rows" :key="company.id" :class="{ land: isLanded('companies', company.id) }">
                <td><RouterLink :to="`/companies/${company.id}`" class="link"><bdi>{{ company.name }}</bdi></RouterLink></td>
                <td><StatusBadge of="companyTypes" :value="company.type" /></td>
                <td class="text-soft"><bdi>{{ company.city || '—' }}</bdi></td>
                <td class="text-soft"><bdi>{{ company.owner.name }}</bdi></td>
                <td class="num">{{ company.contacts_count }}</td>
                <td class="num">{{ company.open_deals_count }}</td>
                <td class="num">{{ money(company.open_deals_value) }}</td>
                <td class="text-end">
                    <button class="row-action" @click="editing = company">{{ t('common.edit') }}</button>
                    <button class="row-action-danger" @click="deleting = company">{{ t('common.delete') }}</button>
                </td>
            </tr>
        </ListTable>
    </Panel>

    <!-- A new company opens right away: the next step is adding its contacts or first deal. -->
    <CompanyFormModal :open="creating" @close="creating = false" @saved="(company) => router.push(`/companies/${company.id}`)" />
    <CompanyImportModal :open="importing" @close="importing = false" @saved="list.load" />
    <CompanyFormModal :open="Boolean(editing)" :company="editing" @close="editing = null" @saved="list.load" />
    <ConfirmDialog
        :open="Boolean(deleting)"
        :title="t('companies.deleteTitle')"
        :message="deleting ? t('companies.deleteText', { name: isolate(deleting.name) }) : ''"
        :action="() => api.del(`/companies/${deleting.id}`)"
        @close="deleting = null"
        @done="deleted"
    />
</template>
