<script setup>
import { t } from '../kit/i18n';
import EmptyState from './EmptyState.vue';
import LoadError from './LoadError.vue';
import Pagination from './Pagination.vue';
import Skeleton from './Skeleton.vue';

/**
 * The table every list page shares: error message, empty message, loading rows, sideways scrolling and the pager.
 * `list` comes from useList(). Slots: `head` (the <th> cells), default (the <tr> rows), `empty` (a button for the empty state).
 */
defineProps({
    list: { type: Object, required: true },
    columns: { type: Number, required: true }, // how many cells the loading rows draw
    what: { type: String, required: true }, // names the messages: empty.companies, errors.load.companies
    filtered: Boolean, // a filter is on, so an empty result does not mean there is no data at all
});
</script>

<template>
    <LoadError v-if="list.error" :error="list.error" :what="what" @retry="list.load" />
    <EmptyState v-else-if="!list.loading && !list.rows.length" :title="filtered ? t('empty.filtered') : t(`empty.${what}`)">
        <slot v-if="!filtered" name="empty" />
    </EmptyState>
    <template v-else>
        <div class="table-scroll" :aria-busy="list.loading">
            <table class="data-table transition-opacity" :class="list.loading && list.rows.length ? 'opacity-60' : ''">
                <thead>
                    <tr><slot name="head" /></tr>
                </thead>
                <tbody>
                    <template v-if="!list.rows.length">
                        <tr v-for="row in 8" :key="row">
                            <td v-for="column in columns" :key="column"><Skeleton class="h-5 w-full min-w-12" /></td>
                        </tr>
                    </template>
                    <slot v-else />
                </tbody>
            </table>
        </div>
        <Pagination :meta="list.meta" @change="list.goTo" />
    </template>
</template>
