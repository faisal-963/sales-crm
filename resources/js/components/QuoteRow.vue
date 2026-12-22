<script setup>
import { date, money, percent } from '../format';
import { t } from '../kit/i18n';
import { isLanded } from '../landed';
import Badge from './Badge.vue';
import StatusBadge from './StatusBadge.vue';

/** One quote as a table row (the Quotes page and the deal page). `full` adds the company, deal and author columns. */
defineProps({ quote: { type: Object, required: true }, full: Boolean });
</script>

<template>
    <tr :class="{ land: isLanded('quotes', quote.id) }">
        <td><RouterLink :to="`/quotes/${quote.id}`" class="link"><bdi>{{ quote.number }}</bdi></RouterLink></td>
        <template v-if="full">
            <td><RouterLink :to="`/companies/${quote.company.id}`" class="quiet-link"><bdi>{{ quote.company.name }}</bdi></RouterLink></td>
            <td><RouterLink :to="`/deals/${quote.deal.id}`" class="quiet-link"><bdi>{{ quote.deal.title }}</bdi></RouterLink></td>
        </template>
        <td><StatusBadge of="quoteStatuses" :value="quote.status" /></td>
        <td class="num">{{ percent(quote.discount_percent) }}</td>
        <td class="num font-semibold">{{ money(quote.total) }}</td>
        <td class="text-soft">
            {{ date(quote.valid_until) }}
            <Badge v-if="quote.is_expired" tone="danger" class="ms-1">{{ t('quotes.expired') }}</Badge>
        </td>
        <td v-if="full" class="text-soft"><bdi>{{ quote.created_by.name }}</bdi></td>
    </tr>
</template>
