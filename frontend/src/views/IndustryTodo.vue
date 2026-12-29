<script setup lang="ts">
import SkeletonCard from '@/components/common/SkeletonCard.vue'
import { useLastKnownCount } from '@/composables/useLastKnownCount'
import { computed, onBeforeUnmount, onMounted, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import MainLayout from '@/layouts/MainLayout.vue'
import IndustryModuleTabs from '@/components/industry-module/IndustryModuleTabs.vue'
import TodoPlaceGroup from '@/components/industry-todo/TodoPlaceGroup.vue'
import ErrorBanner from '@/components/common/ErrorBanner.vue'
import { useGroupPlaceActionsStore } from '@/stores/group-industry/placeActions'
import { useSyncStore } from '@/stores/sync'
import { openActionRowCount } from '@/utils/identicalActions'
import { groupActionsByPlace } from '@/utils/todoPlaces'

const { t } = useI18n()
const placeActionsStore = useGroupPlaceActionsStore()
const syncStore = useSyncStore()

const groups = computed(() => groupActionsByPlace(placeActionsStore.actions))
const projectCount = computed(() => new Set(placeActionsStore.actions.map(action => action.projectId)).size)
const hasActions = computed(() => placeActionsStore.actions.length > 0)
const knownPlaceCount = useLastKnownCount('todo-places', () => groups.value.length)
const isLoadingFirstRead = computed(() => placeActionsStore.loading && !hasActions.value)
const isEmpty = computed(() => !placeActionsStore.loading && placeActionsStore.error === null && !hasActions.value)
const summary = computed(() => t('industryTodo.summary', {
  actions: t('industryTodo.actionsCount', openActionRowCount(placeActionsStore.actions)),
  projects: t('industryTodo.projectsCount', projectCount.value),
}))

onMounted(() => {
  placeActionsStore.showKeptAll()
  void placeActionsStore.fetchAll()
})

onBeforeUnmount(() => placeActionsStore.dropKept())

watch(() => syncStore.getSyncProgress('industry-project'), () => {
  void placeActionsStore.fetchAll()
})
</script>

<template>
  <MainLayout>
    <IndustryModuleTabs active="todo" />
    <div data-testid="todo-page" class="max-w-3xl">
      <ErrorBanner v-if="placeActionsStore.error" :message="placeActionsStore.error" />
      <div class="border border-slate-800 bg-slate-950">
        <div class="flex items-center gap-2 border-b border-slate-800 px-3 py-2.5">
          <h2 class="font-display text-base font-semibold tracking-wide text-slate-100">{{ t('industryTodo.title') }}</h2>
          <span v-if="hasActions" class="text-xs text-slate-400">{{ summary }}</span>
        </div>
        <p v-if="placeActionsStore.isShowingKept" data-testid="industry-todo-refreshing" role="status" class="px-3 pt-2 text-xs text-cyan-300">{{ t('industryTodo.refreshing') }}</p>
        <SkeletonCard v-if="isLoadingFirstRead" data-testid="todo-loading" :count="knownPlaceCount" :label="t('industryTodo.loading')" class="p-3" />
        <p v-else-if="isEmpty" data-testid="todo-empty" class="px-3 py-6 text-sm text-slate-400">{{ t('industryTodo.empty') }}</p>
        <TodoPlaceGroup v-for="group in groups" :key="group.key" :group="group" />
      </div>
    </div>
  </MainLayout>
</template>
