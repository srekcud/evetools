import { nextTick, ref } from 'vue'
import { useStructuresStore } from '@/stores/industry/structures'
import type { RigOption } from '@/stores/industry'
import { MAX_RIGS, useAvailableRigs, useStructureRigPicker } from '@/composables/useStructureRigPicker'
import { mountComposable } from './mountComposable'

function rig(name: string, size: RigOption['size']): RigOption {
  return { name, bonus: 2, category: 'Test', size, targetCategories: [] }
}

const MEDIUM_MANUFACTURING = rig('Standup M-Set Alpha Manufacturing', 'M')
const LARGE_MANUFACTURING = rig('Standup L-Set Alpha Manufacturing', 'L')
const MEDIUM_REACTION = rig('Standup M-Set Beta Reactor', 'M')
const LARGE_REACTION = rig('Standup L-Set Beta Reactor', 'L')
const MANY_RIGS = Array.from({ length: 12 }, (_, index) => rig(`Standup M-Set Mass ${index}`, 'M'))

function loadRigOptions(manufacturing: RigOption[], reaction: RigOption[]): void {
  useStructuresStore().rigOptions = { manufacturing, reaction }
}

function mountPicker(structureType: string, selectedRigs: string[] = []) {
  const type = ref(structureType)
  const rigs = ref<string[]>(selectedRigs)
  const { result } = mountComposable(() => useStructureRigPicker(type, rigs))
  return { picker: result, type, rigs }
}

describe('useAvailableRigs', () => {
  it('offers the rigs of the structure family and size, none for an NPC station', () => {
    const type = ref('raitaru')
    const { result: available } = mountComposable(() => useAvailableRigs(type))
    loadRigOptions([MEDIUM_MANUFACTURING, LARGE_MANUFACTURING], [MEDIUM_REACTION, LARGE_REACTION])

    const seen: Record<string, string[]> = {}
    for (const structureType of ['raitaru', 'azbel', 'athanor', 'tatara', 'engineering_complex', 'refinery', 'station']) {
      type.value = structureType
      seen[structureType] = available.value.map(candidate => candidate.name)
    }

    expect(seen).toEqual({
      raitaru: [MEDIUM_MANUFACTURING.name],
      azbel: [LARGE_MANUFACTURING.name],
      athanor: [MEDIUM_REACTION.name],
      tatara: [LARGE_REACTION.name],
      engineering_complex: [MEDIUM_MANUFACTURING.name, LARGE_MANUFACTURING.name],
      refinery: [MEDIUM_REACTION.name, LARGE_REACTION.name],
      station: [],
    })
  })

  it('offers nothing while the rig options are not loaded', () => {
    const { result: available } = mountComposable(() => useAvailableRigs(ref('raitaru')))

    expect(available.value).toEqual([])
  })
})

describe('useStructureRigPicker', () => {
  it('finds rigs by name from two characters, hides the selected ones and caps the list', () => {
    const { picker, rigs } = mountPicker('raitaru')
    loadRigOptions([MEDIUM_MANUFACTURING, ...MANY_RIGS], [])

    picker.rigSearchQuery.value = 'm'
    const tooShort = picker.filteredRigs.value.length
    picker.rigSearchQuery.value = 'mass'
    const capped = picker.filteredRigs.value.length
    rigs.value = [MANY_RIGS[0].name]
    picker.rigSearchQuery.value = 'mass 0'
    const hidden = picker.filteredRigs.value.length

    expect({ tooShort, capped, hidden }).toEqual({ tooShort: 0, capped: 10, hidden: 0 })
  })

  it('adds a rig once, clears the search and refuses a rig beyond the maximum', () => {
    const { picker, rigs } = mountPicker('raitaru')
    loadRigOptions(MANY_RIGS, [])
    picker.rigSearchQuery.value = 'mass'
    picker.showRigDropdown.value = true

    picker.addRig(MANY_RIGS[0])
    picker.addRig(MANY_RIGS[0])
    const afterDuplicate = [...rigs.value]
    const searchAfterAdd = { query: picker.rigSearchQuery.value, open: picker.showRigDropdown.value }
    picker.addRig(MANY_RIGS[1])
    picker.addRig(MANY_RIGS[2])
    picker.addRig(MANY_RIGS[3])

    expect({ afterDuplicate, searchAfterAdd, total: rigs.value.length, canAdd: picker.canAddMoreRigs.value }).toEqual({
      afterDuplicate: [MANY_RIGS[0].name],
      searchAfterAdd: { query: '', open: false },
      total: MAX_RIGS,
      canAdd: false,
    })
  })

  it('removes a selected rig', () => {
    const { picker, rigs } = mountPicker('raitaru', ['a', 'b', 'c'])

    picker.removeRig('b')
    picker.removeRig('missing')

    expect(rigs.value).toEqual(['a', 'c'])
  })

  it('describes a selected rig it does not know with neutral values', () => {
    const { picker } = mountPicker('raitaru', ['Retired rig'])
    loadRigOptions([MEDIUM_MANUFACTURING], [])

    expect(picker.selectedRigsInfo.value).toEqual([
      { name: 'Retired rig', bonus: 0, category: '', size: 'M', targetCategories: [] },
    ])
  })

  it('clears the search when the structure type changes', async () => {
    const { picker, type } = mountPicker('raitaru')
    picker.rigSearchQuery.value = 'alpha'

    type.value = 'athanor'
    await nextTick()

    expect(picker.rigSearchQuery.value).toBe('')
  })

  it('reports no rig found only for an open dropdown with a real query', () => {
    const { picker } = mountPicker('raitaru')
    loadRigOptions([MEDIUM_MANUFACTURING], [])
    picker.rigSearchQuery.value = 'zzz'
    const closed = picker.showsNoRigFound.value
    picker.showRigDropdown.value = true

    expect({ closed, open: picker.showsNoRigFound.value }).toEqual({ closed: false, open: true })
  })
})
