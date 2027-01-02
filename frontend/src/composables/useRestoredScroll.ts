import { nextTick, watch, type Ref } from 'vue'

export function useRestoredScroll(region: Ref<{ scrollTop: number } | null>, covered: Ref<boolean>): void {
  let savedTop = 0
  watch(covered, async isCovered => {
    const element = region.value
    if (element === null) return
    if (isCovered) {
      savedTop = element.scrollTop
      await nextTick()
      element.scrollTop = 0
      return
    }
    await nextTick()
    element.scrollTop = savedTop
  })
}
