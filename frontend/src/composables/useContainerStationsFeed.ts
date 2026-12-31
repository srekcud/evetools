import { watch, type Ref } from 'vue'
import { useCoalescedGroupProjectEvents } from '@/composables/useCoalescedGroupProjectEvents'
import { useRefetchOnReconnect } from '@/composables/useRefetchOnReconnect'
import { useGroupContainerStationsStore } from '@/stores/group-industry/containerStations'

export function useContainerStationsFeed(
  projectId: Readonly<Ref<string>>,
  containerNames: Readonly<Ref<readonly string[]>>,
  sectionOpen: Readonly<Ref<boolean>>,
): void {
  const containerStationsStore = useGroupContainerStationsStore()

  function read(): void {
    void containerStationsStore.fetchStations(projectId.value)
  }

  watch(() => [projectId.value, containerNames.value.join('\n')], read, { immediate: true })

  watch(sectionOpen, open => {
    if (open) read()
  })

  useCoalescedGroupProjectEvents(
    () => projectId.value,
    () => {
      if (sectionOpen.value) read()
    },
  )

  useRefetchOnReconnect(() => {
    if (sectionOpen.value) read()
  })
}
