import { nextTick, ref } from 'vue'
import { useRestoredScroll } from '@/composables/useRestoredScroll'
import { mountComposable } from './mountComposable'

describe('useRestoredScroll', () => {
  function setup(scrollTop: number) {
    const region = ref<{ scrollTop: number } | null>({ scrollTop })
    const covered = ref(false)
    mountComposable(() => {
      useRestoredScroll(region, covered)
      return true
    })
    return { region, covered }
  }

  it('scrolls to the top while covered and puts the reading position back when uncovered', async () => {
    const { region, covered } = setup(480)

    covered.value = true
    await nextTick()
    await nextTick()
    expect(region.value?.scrollTop).toBe(0)

    covered.value = false
    await nextTick()
    await nextTick()
    expect(region.value?.scrollTop).toBe(480)
  })

  it('keeps the position saved at the last cover when the pilot panel opens twice', async () => {
    const { region, covered } = setup(120)

    covered.value = true
    await nextTick()
    await nextTick()
    covered.value = false
    await nextTick()
    await nextTick()
    if (region.value !== null) region.value.scrollTop = 900
    covered.value = true
    await nextTick()
    await nextTick()
    covered.value = false
    await nextTick()
    await nextTick()

    expect(region.value?.scrollTop).toBe(900)
  })

  it('does nothing while the region is not mounted', async () => {
    const region = ref<{ scrollTop: number } | null>(null)
    const covered = ref(false)
    mountComposable(() => {
      useRestoredScroll(region, covered)
      return true
    })

    covered.value = true
    await nextTick()

    expect(region.value).toBeNull()
  })
})
