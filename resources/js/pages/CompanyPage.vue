<script setup>
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import { api } from '../api';
import { date, isolate, money, websiteUrl } from '../format';
import { t } from '../kit/i18n';
import { isLanded } from '../landed';
import { toast } from '../toast';
import { useResource } from '../composables/useResource';
import Badge from '../components/Badge.vue';
import CompanyActivities from '../components/CompanyActivities.vue';
import ContactName from '../components/ContactName.vue';
import CustomFacts from '../components/CustomFacts.vue';
import CompanyFormModal from '../components/CompanyFormModal.vue';
import ConfirmDialog from '../components/ConfirmDialog.vue';
import ContactFormModal from '../components/ContactFormModal.vue';
import DealFormModal from '../components/DealFormModal.vue';
import DetailSkeleton from '../components/DetailSkeleton.vue';
import EmptyState from '../components/EmptyState.vue';
import Fact from '../components/Fact.vue';
import LoadError from '../components/LoadError.vue';
import PageHeader from '../components/PageHeader.vue';
import Panel from '../components/Panel.vue';
import StatusBadge from '../components/StatusBadge.vue';

const props = defineProps({ id: String });
const router = useRouter();

const resource = useResource(() => `/companies/${props.id}`);
const company = computed(() => resource.data);

const dialog = ref(''); // the open dialog: 'edit', 'delete', 'contact' or 'deal'
const editingContact = ref(null); // null while adding
const deletingContact = ref(null);

function openContact(contact = null) {
    editingContact.value = contact;
    dialog.value = 'contact';
}

function deleted() {
    toast.success(t('companies.deleted', { name: isolate(company.value.name) }));
    router.push('/companies');
}

function contactDeleted() {
    toast.success(t('contacts.deleted', { name: isolate(deletingContact.value.name) }));
    resource.load();
}
</script>

<template>
    <LoadError v-if="resource.error" :error="resource.error" what="company" @retry="resource.load">
        <RouterLink to="/companies" class="btn">{{ t('companies.back') }}</RouterLink>
    </LoadError>
    <DetailSkeleton v-else-if="!company" />
    <template v-else>
        <p class="mb-1"><StatusBadge of="companyTypes" :value="company.type" /></p>
        <PageHeader :title="company.name" :subtitle="[company.industry, company.city].filter(Boolean).join(' · ')">
            <div class="flex flex-wrap gap-2">
                <button class="btn-secondary btn-delete" @click="dialog = 'delete'">{{ t('common.delete') }}</button>
                <button class="btn-secondary" @click="dialog = 'edit'">{{ t('common.edit') }}</button>
                <button class="btn" @click="dialog = 'deal'">{{ t('deals.new') }}</button>
            </div>
        </PageHeader>

        <div class="grid items-start gap-1 lg:grid-cols-3">
            <div class="min-w-0 space-y-1 lg:col-span-2">
                <Panel :title="t('companies.deals')">
                    <EmptyState v-if="!company.deals.length" :title="t('companies.noDeals')">
                        <button class="btn" @click="dialog = 'deal'">{{ t('deals.new') }}</button>
                    </EmptyState>
                    <div v-else class="table-scroll">
                        <table class="data-table">
                            <thead><tr><th>{{ t('fields.title') }}</th><th>{{ t('fields.stage') }}</th><th class="num">{{ t('fields.value') }}</th><th>{{ t('deals.expectedClose') }}</th></tr></thead>
                            <tbody>
                                <tr v-for="deal in company.deals" :key="deal.id" :class="{ land: isLanded('deals', deal.id) }">
                                    <td><RouterLink :to="`/deals/${deal.id}`" class="link"><bdi>{{ deal.title }}</bdi></RouterLink></td>
                                    <td><StatusBadge of="stages" :value="deal.stage" /></td>
                                    <td class="num">{{ money(deal.value) }}</td>
                                    <td class="text-soft">
                                        {{ date(deal.expected_close_date) }}
                                        <Badge v-if="deal.is_overdue" tone="danger" class="ms-1">{{ t('common.overdue') }}</Badge>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </Panel>

                <Panel :title="t('nav.contacts')">
                    <template #actions><button class="btn-secondary btn-small" @click="openContact()">{{ t('contacts.add') }}</button></template>
                    <EmptyState v-if="!company.contacts.length" :title="t('contacts.none')" />
                    <div v-else class="table-scroll">
                        <table class="data-table">
                            <thead><tr><th>{{ t('fields.name') }}</th><th>{{ t('fields.email') }}</th><th>{{ t('fields.phone') }}</th><th><span class="sr-only">{{ t('common.actions') }}</span></th></tr></thead>
                            <tbody>
                                <tr v-for="contact in company.contacts" :key="contact.id" :class="{ land: isLanded('contacts', contact.id) }">
                                    <td>
                                        <ContactName :contact="contact"><span v-if="contact.job_title" class="block text-sm text-soft"><bdi>{{ contact.job_title }}</bdi></span></ContactName>
                                    </td>
                                    <td><a v-if="contact.email" :href="`mailto:${contact.email}`" class="quiet-link"><bdi>{{ contact.email }}</bdi></a><template v-else>—</template></td>
                                    <td><a v-if="contact.phone" :href="`tel:${contact.phone}`" class="quiet-link"><bdi dir="ltr">{{ contact.phone }}</bdi></a><template v-else>—</template></td>
                                    <td class="text-end">
                                        <button class="row-action" @click="openContact(contact)">{{ t('common.edit') }}</button>
                                        <button class="row-action-danger" @click="deletingContact = contact">{{ t('common.delete') }}</button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </Panel>

                <CompanyActivities :company="company" />
            </div>

            <Panel :title="t('companies.details')">
                <dl class="grid grid-cols-2 gap-4 lg:grid-cols-1">
                    <Fact :label="t('fields.owner')" :value="company.owner.name" />
                    <Fact :label="t('companies.openDeals')">{{ t('deals.count', { n: company.open_deals_count }) }} · {{ money(company.open_deals_value) }}</Fact>
                    <Fact :label="t('fields.email')"><a v-if="company.email" :href="`mailto:${company.email}`" class="link"><bdi>{{ company.email }}</bdi></a><template v-else>—</template></Fact>
                    <Fact :label="t('fields.phone')"><a v-if="company.phone" :href="`tel:${company.phone}`" class="link"><bdi dir="ltr">{{ company.phone }}</bdi></a><template v-else>—</template></Fact>
                    <Fact :label="t('fields.website')">
                        <a v-if="company.website" :href="websiteUrl(company.website)" target="_blank" rel="noopener noreferrer" class="link"><bdi dir="ltr">{{ company.website }}</bdi></a>
                        <template v-else>—</template>
                    </Fact>
                    <CustomFacts entity="company" :record="company" />
                    <Fact :label="t('companies.added')" :value="date(company.created_at)" />
                    <Fact v-if="company.notes" :label="t('fields.notes')" class="col-span-full"><span class="own-direction block whitespace-pre-line">{{ company.notes }}</span></Fact>
                </dl>
            </Panel>
        </div>

        <CompanyFormModal :open="dialog === 'edit'" :company="company" @close="dialog = ''" @saved="resource.load" />
        <ContactFormModal :open="dialog === 'contact'" :contact="editingContact" :company="company" @close="dialog = ''" @saved="resource.load" />
        <DealFormModal :open="dialog === 'deal'" :company="company" @close="dialog = ''" @saved="resource.load" />
        <ConfirmDialog
            :open="dialog === 'delete'"
            :title="t('companies.deleteTitle')"
            :message="t('companies.deleteText', { name: isolate(company.name) })"
            :action="() => api.del(`/companies/${company.id}`)"
            @close="dialog = ''"
            @done="deleted"
        />
        <ConfirmDialog
            :open="Boolean(deletingContact)"
            :title="t('contacts.deleteTitle')"
            :message="deletingContact ? t('contacts.deleteText', { name: isolate(deletingContact.name) }) : ''"
            :action="() => api.del(`/contacts/${deletingContact.id}`)"
            @close="deletingContact = null"
            @done="contactDeleted"
        />
    </template>
</template>
