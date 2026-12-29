import { computed, ref, watch, type Ref } from 'vue'
import { useGroupInventionStore } from '@/stores/group-industry/invention'
import type { GroupProject } from '@/stores/group-industry/types'
import { useOptionalTabQuery } from '@/composables/useOptionalTabQuery'
import { DETAIL_TABS, sectionOrderOfStatus, type ProjectDetailTab } from '@/views/GroupIndustry/projectDetailTabs'

const TEAM_ONLY_TABS: readonly ProjectDetailTab[] = ['contributions', 'members']
const INVENTION_TABS: readonly ProjectDetailTab[] = ['invention']
const PERSONAL_USE_HIDDEN_TABS: readonly ProjectDetailTab[] = ['sales']

interface DetailTabsOptions {
  project: Readonly<Ref<GroupProject | null>>
  isWorkedOnAlone: Readonly<Ref<boolean>>
  isTeamUnknownOnSoloProject: Readonly<Ref<boolean>>
}

export function useGroupIndustryDetailTabs({ project, isWorkedOnAlone, isTeamUnknownOnSoloProject }: DetailTabsOptions) {
  const inventionStore = useGroupInventionStore()
  const openTab = useOptionalTabQuery<ProjectDetailTab>(DETAIL_TABS)

  const hasNoInventedProduct = computed(() => {
    if (project.value?.excludesInvention === true) return true
    return inventionStore.knownToHaveNoProduct
  })
  const hiddenTabs = computed<ProjectDetailTab[]>(() => [
    ...(isWorkedOnAlone.value || isTeamUnknownOnSoloProject.value ? TEAM_ONLY_TABS : []),
    ...(hasNoInventedProduct.value ? INVENTION_TABS : []),
    ...(project.value?.personalUse ? PERSONAL_USE_HIDDEN_TABS : []),
  ])
  const orderedTabs = computed<ProjectDetailTab[]>(() =>
    project.value === null
      ? []
      : sectionOrderOfStatus(project.value.status).filter(tab => !hiddenTabs.value.includes(tab))
  )
  const activeTab = computed<ProjectDetailTab | null>({
    get: () => (openTab.value !== null && !hiddenTabs.value.includes(openTab.value) ? openTab.value : null),
    set: (tab) => { openTab.value = tab },
  })
  const sectionsRoot = ref<HTMLElement | null>(null)
  let sectionToggledByUser = false

  function toggleSection(tab: ProjectDetailTab): void {
    const closing = activeTab.value === tab
    sectionToggledByUser = closing
    activeTab.value = closing ? null : tab
  }

  watch([activeTab, sectionsRoot], ([tab]) => {
    const toggledByUser = sectionToggledByUser
    sectionToggledByUser = false
    if (tab === null || toggledByUser) return
    sectionsRoot.value?.querySelector(`[data-section="${tab}"]`)?.scrollIntoView?.({ behavior: 'smooth', block: 'start' })
  }, { flush: 'post', immediate: true })

  return { openTab, activeTab, orderedTabs, sectionsRoot, toggleSection }
}
