<script setup lang="ts">
import { computed, onMounted, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import ModuleTabBar, { type ModuleTab } from '@/components/layout/ModuleTabBar.vue'
import { allNavEntries } from '@/constants/sidebarNavigation'
import { useGroupPlaceActionsStore } from '@/stores/group-industry/placeActions'
import { useSyncStore } from '@/stores/sync'

export type IndustryModulePage = 'workshop' | 'todo' | 'projects' | 'analysis' | 'production' | 'factory' | 'revenue'

const TODO_TAB_ID: IndustryModulePage = 'todo'
const UNREADABLE_COUNT = '?'
const INDUSTRY_MODULE_ID = 'industry'

const props = defineProps<{
  active: IndustryModulePage
}>()

const { t } = useI18n()
const placeActionsStore = useGroupPlaceActionsStore()
const syncStore = useSyncStore()

const industryPages = allNavEntries.find(module => module.id === INDUSTRY_MODULE_ID)?.pages ?? []

const todoCount = computed<number | string | undefined>(() => {
  if (placeActionsStore.openActionCountFailed) return UNREADABLE_COUNT
  const count = placeActionsStore.openActionCount
  return count === null || count === 0 ? undefined : count
})

const tabs = computed<ModuleTab[]>(() => industryPages
  .filter(page => page.secondary !== true && page.id !== undefined)
  .map(page => ({
    id: page.id as string,
    label: t(page.labelKey),
    to: page.route,
    count: page.id === TODO_TAB_ID ? todoCount.value : undefined,
  })))

function readCount(read: () => Promise<void>): void {
  if (props.active !== TODO_TAB_ID) {
    void read()
  }
}

onMounted(() => readCount(placeActionsStore.fetchOpenActionCount))

watch(() => syncStore.getSyncProgress('industry-project'), () => readCount(placeActionsStore.refreshOpenActionCount))
</script>

<template>
  <ModuleTabBar :tabs="tabs" :active-id="active" :aria-label="t('nav.industry')" settings-section="industry" class="mb-6" />
</template>
