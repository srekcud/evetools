import { ref } from 'vue'
import { useGroupIndustryDetailSourcing } from '@/composables/useGroupIndustryDetailSourcing'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import { sourcingStorageKey } from '@/views/GroupIndustry/sourcingCollapse'
import { bomLine, PROJECT_ID } from '../views/GroupIndustry/projectCockpitFixtures'
import { mountComposable } from './mountComposable'

function mountSourcing(purchasesToDeliverCount: number | null, purchasesToDeliverUnknownCount: number | null = 0) {
  const { result, wrapper } = mountComposable(() => {
    const store = useGroupProjectStore()
    store.bomItems = [bomLine({ id: 'line-1', typeId: 34, typeName: 'Tritanium', isFulfilled: true })]
    return useGroupIndustryDetailSourcing(ref(PROJECT_ID), ref(purchasesToDeliverCount), ref(purchasesToDeliverUnknownCount))
  })
  return { sourcing: result, wrapper }
}

beforeEach(() => {
  localStorage.clear()
})

describe('useGroupIndustryDetailSourcing', () => {
  it('collapses the sourcing once every material is covered and nothing is left to deliver', () => {
    const { sourcing } = mountSourcing(0)

    expect(sourcing.sourcingComplete.value).toBe(true)
    expect(sourcing.sourcingCollapsed.value).toBe(true)
  })

  it('stays open while purchases are still to deliver', () => {
    const { sourcing } = mountSourcing(2)

    expect(sourcing.sourcingComplete.value).toBe(false)
    expect(sourcing.sourcingCollapsed.value).toBe(false)
  })

  it('stays open while some purchases cannot be read', () => {
    const { sourcing } = mountSourcing(0, 1)

    expect(sourcing.sourcingComplete.value).toBe(false)
    expect(sourcing.sourcingCollapsed.value).toBe(false)
  })

  it('keeps the choice of the user in the local storage when toggled', () => {
    const { sourcing } = mountSourcing(0)

    sourcing.toggleSourcing()

    expect(sourcing.sourcingCollapsed.value).toBe(false)
    expect(localStorage.getItem(sourcingStorageKey(PROJECT_ID))).toBe('open')
  })

  it('restores the stored choice on mount', () => {
    localStorage.setItem(sourcingStorageKey(PROJECT_ID), 'open')

    const { sourcing } = mountSourcing(0)

    expect(sourcing.sourcingCollapsed.value).toBe(false)
  })
})
