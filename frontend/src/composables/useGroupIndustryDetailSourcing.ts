import { computed, ref, watch, type Ref } from 'vue'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import { isSourcingCollapsed, isSourcingComplete, readSourcingOverride, writeSourcingOverride, type SourcingOverride } from '@/views/GroupIndustry/sourcingCollapse'

export function useGroupIndustryDetailSourcing(projectId: Readonly<Ref<string>>, purchasesToDeliverCount: Readonly<Ref<number | null>>, purchasesToDeliverUnknownCount: Readonly<Ref<number | null>>) {
  const projectStore = useGroupProjectStore()
  const sourcingOverride = ref<SourcingOverride | null>(null)
  const sourcingComplete = computed(() => isSourcingComplete(projectStore.materials, purchasesToDeliverCount.value, purchasesToDeliverUnknownCount.value))
  const sourcingCollapsed = computed(() => isSourcingCollapsed(sourcingComplete.value, sourcingOverride.value))

  watch(projectId, id => {
    sourcingOverride.value = readSourcingOverride(localStorage, id)
  }, { immediate: true })

  function toggleSourcing(): void {
    const next: SourcingOverride = sourcingCollapsed.value ? 'open' : 'closed'
    sourcingOverride.value = next
    writeSourcingOverride(localStorage, projectId.value, next)
  }

  return { sourcingComplete, sourcingCollapsed, toggleSourcing }
}
