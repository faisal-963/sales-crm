<script setup>
import { ref } from 'vue';
import { api } from '../api';
import { auth } from '../auth';
import { isolate, money } from '../format';
import { t } from '../kit/i18n';
import { isLanded } from '../landed';
import { withCurrency } from '../setup';
import { toast } from '../toast';
import { useList } from '../composables/useList';
import { useNewForm } from '../composables/useNewForm';
import ConfirmDialog from '../components/ConfirmDialog.vue';
import ListTable from '../components/ListTable.vue';
import PageHeader from '../components/PageHeader.vue';
import Panel from '../components/Panel.vue';
import ProductFormModal from '../components/ProductFormModal.vue';
import SearchInput from '../components/SearchInput.vue';

/** The price list. Everybody reads it, admins change it. */
const search = ref('');
const list = useList('/products', () => ({ search: search.value }));

const creating = useNewForm();
const editing = ref(null);
const deleting = ref(null);

function deleted() {
    toast.success(t('products.deleted', { name: isolate(deleting.value.name) }));
    list.load();
}
</script>

<template>
    <PageHeader :title="t('nav.products')" :subtitle="t('products.subtitle')">
        <button v-if="auth.can('customize')" class="btn" @click="creating = true">{{ t('products.new') }}</button>
    </PageHeader>

    <Panel>
        <SearchInput v-model="search" :placeholder="t('products.search')" :aria-label="t('products.search')" class="mb-4 max-w-xs" />

        <ListTable :list="list" :columns="auth.can('customize') ? 3 : 2" what="products" :filtered="Boolean(search)">
            <template #head>
                <th>{{ t('fields.name') }}</th>
                <th class="num">{{ withCurrency(t('fields.unitPrice')) }}</th>
                <th v-if="auth.can('customize')"><span class="sr-only">{{ t('common.actions') }}</span></th>
            </template>

            <tr v-for="product in list.rows" :key="product.id" :class="{ land: isLanded('products', product.id) }">
                <td class="font-semibold"><bdi>{{ product.name }}</bdi></td>
                <td class="num">{{ money(product.unit_price) }}</td>
                <td v-if="auth.can('customize')" class="text-end">
                    <button class="row-action" @click="editing = product">{{ t('common.edit') }}</button>
                    <button class="row-action-danger" @click="deleting = product">{{ t('common.delete') }}</button>
                </td>
            </tr>
        </ListTable>
    </Panel>

    <ProductFormModal :open="(creating && auth.can('customize')) || Boolean(editing)" :product="editing" @close="((creating = false), (editing = null))" @saved="list.load" />
    <ConfirmDialog
        :open="Boolean(deleting)"
        :title="t('products.deleteTitle')"
        :message="deleting ? t('products.deleteText', { name: isolate(deleting.name) }) : ''"
        :action="() => api.del(`/products/${deleting.id}`)"
        @close="deleting = null"
        @done="deleted"
    />
</template>
