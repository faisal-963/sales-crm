<script setup>
import { computed } from 'vue';
import { percent } from '../format';
import { t } from '../kit/i18n';
import { nameOf } from '../setup';
import { useSetupAdmin } from '../composables/useSetupAdmin';
import DetailSkeleton from '../components/DetailSkeleton.vue';
import LoadError from '../components/LoadError.vue';
import PageHeader from '../components/PageHeader.vue';
import SetupBusiness from '../components/setup/SetupBusiness.vue';
import SetupSection from '../components/setup/SetupSection.vue';
import SetupTemplates from '../components/setup/SetupTemplates.vue';
import Tabs from '../components/Tabs.vue';

/** Makes the CRM fit any line of work, without code: a ready-made template, then every detail by hand. Admins only. */
const props = defineProps({ tab: String });

const admin = useSetupAdmin();
const tabs = computed(() => ['templates', 'stages', 'types', 'fields', 'business'].map((key) => ({ key, label: t(`setup.tabs.${key}`), to: { query: { tab: key } } })));

const stages = computed(() => admin.data.stages.filter((stage) => !stage.deleted).map((stage) => ({ ...stage, fixed: !stage.open, pinned: !stage.open })));
const usedBy = (list) => (item) => admin.data.usage[list][item.key] ?? 0;
const TYPE_LISTS = { company_types: 'client', activity_types: 'activity' }; // list → the word its count uses
const ENTITIES = ['company', 'contact', 'deal'];
</script>

<template>
    <PageHeader :title="t('nav.customize')" :subtitle="t('setup.subtitle')" />
    <Tabs :tabs="tabs" :current="props.tab" />

    <LoadError v-if="admin.error" :error="admin.error" what="setup" @retry="admin.load" />
    <DetailSkeleton v-else-if="!admin.data" />

    <SetupTemplates v-else-if="tab === 'templates'" :admin="admin" />

    <SetupSection v-else-if="tab === 'stages'" kind="stages" :title="t('setup.tabs.stages')" :hint="t('setup.stagesHint')" :items="stages" :usage="usedBy('stages')" :admin="admin">
        <template #note="{ item }">
            {{ t('deals.likely', { percent: percent(item.probability) }) }} · {{ t('deals.count', { n: usedBy('stages')(item) }) }}
            <template v-if="item.on_quote_sent"> · {{ t('setup.quoteStage') }}</template>
        </template>
    </SetupSection>

    <div v-else-if="tab === 'types'" class="grid items-start gap-1 lg:grid-cols-2">
        <SetupSection
            v-for="(counted, list) in TYPE_LISTS"
            :key="list"
            kind="choices"
            :title="t(`setup.lists.${list}`)"
            :hint="t(`setup.listHints.${list}`)"
            :items="admin.data[list]"
            :usage="usedBy(list)"
            :fixed-values="{ list }"
            :admin="admin"
        >
            <template #note="{ item }">{{ t(`setup.counts.${counted}`, { n: usedBy(list)(item) }) }}</template>
        </SetupSection>
    </div>

    <template v-else-if="tab === 'fields'">
        <p class="mb-4 text-soft">{{ t('setup.fieldsHint') }}</p>
        <div class="grid items-start gap-1 lg:grid-cols-3">
            <SetupSection
                v-for="entity in ENTITIES"
                :key="entity"
                kind="fields"
                :title="t(`setup.entities.${entity}`)"
                :items="admin.data.fields[entity]"
                :usage="(item) => admin.data.usage.fields[item.id] ?? 0"
                :fixed-values="{ entity }"
                :admin="admin"
            >
                <template #note="{ item }">
                    {{ t(`setup.types.${item.type}`) }}<template v-if="item.required"> · {{ t('setup.requiredShort') }}</template>
                    <template v-if="item.options">: {{ item.options.map(nameOf).join(t('common.comma')) }}</template>
                </template>
            </SetupSection>
        </div>
    </template>

    <SetupBusiness v-else :admin="admin" />
</template>
