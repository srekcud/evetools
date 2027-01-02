import { ref } from 'vue'
import { useGroupIndustryDetailEdit } from '@/composables/useGroupIndustryDetailEdit'
import { apiRequest } from '@/services/api'
import type { GroupProject } from '@/stores/group-industry/types'
import { nyxProject, PROJECT_ID, PROJECT_PATH } from '../views/GroupIndustry/projectCockpitFixtures'
import { mountComposable } from './mountComposable'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const KEEPSTAR_ID = 1_042_000_000_001

function mountEdit(project: GroupProject, onMaxJobDurationSaved?: () => void) {
  return mountComposable(() => useGroupIndustryDetailEdit(ref(PROJECT_ID), ref(project), onMaxJobDurationSaved)).result
}

function sentPatch(): Record<string, unknown> {
  const call = vi.mocked(apiRequest).mock.calls.find(([path, options]) => path === PROJECT_PATH && options?.method === 'PATCH')
  return JSON.parse(String(call?.[1]?.body))
}

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockResolvedValue({})
})

describe('useGroupIndustryDetailEdit', () => {
  it('fills the form with the project when the modal opens', () => {
    const edit = mountEdit(nyxProject('in_progress', 'owner', { containerNames: ['Alpha', 'Beta'] }))

    edit.openEditModal()

    expect(edit.showEditModal.value).toBe(true)
    expect(edit.editForm.value).toMatchObject({ name: 'Nyx batch', brokerFeePercent: 2.8, salesTaxPercent: 3.4, private: false })
    expect(edit.editForm.value.containerNames).toContain('Alpha')
    expect(edit.editForm.value.containerNames).toContain('Beta')
  })

  it('warns that the fees are unknown when one of them is empty', () => {
    const edit = mountEdit(nyxProject('in_progress'))
    edit.openEditModal()
    expect(edit.editFeesUnknown.value).toBe(false)

    edit.editForm.value.salesTaxPercent = null

    expect(edit.editFeesUnknown.value).toBe(true)
  })

  it('names the current sell structure, with a fallback on its id', () => {
    const named = mountEdit(nyxProject('in_progress', 'owner', { sellStructureId: KEEPSTAR_ID, sellStructureName: 'Keepstar A' }))
    const unnamed = mountEdit(nyxProject('in_progress', 'owner', { sellStructureId: KEEPSTAR_ID, sellStructureName: null }))

    expect(named.currentSellStructure.value).toEqual({ id: KEEPSTAR_ID, name: 'Keepstar A' })
    expect(unnamed.currentSellStructure.value).toEqual({ id: KEEPSTAR_ID, name: `Structure ${KEEPSTAR_ID}` })
  })

  it('saves the form, leaving the unchanged sell structure and producers out of the patch, then closes the modal', async () => {
    const edit = mountEdit(nyxProject('in_progress'))
    edit.openEditModal()
    edit.editForm.value.name = 'Renamed'

    await edit.handleEditSave()

    expect(sentPatch()).toMatchObject({ name: 'Renamed', brokerFeePercent: 2.8, salesTaxPercent: 3.4, private: false })
    expect(sentPatch()).not.toHaveProperty('sellStructureId')
    expect(sentPatch()).not.toHaveProperty('producerCharacterIds')
    expect(edit.showEditModal.value).toBe(false)
  })

  it('sends the sell structure and the producer characters once they changed', async () => {
    const edit = mountEdit(nyxProject('in_progress', 'owner', { producerCharacterIds: [1, 2] }))
    edit.openEditModal()
    edit.editForm.value.sellStructureId = KEEPSTAR_ID
    edit.editForm.value.producerCharacterIds = [2, 3]

    await edit.handleEditSave()

    expect(sentPatch()).toMatchObject({ sellStructureId: KEEPSTAR_ID, producerCharacterIds: [2, 3] })
  })

  it('keeps the modal open with the error when the save fails', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error('forbidden'))
    const edit = mountEdit(nyxProject('in_progress'))
    edit.openEditModal()

    await edit.handleEditSave()

    expect(edit.showEditModal.value).toBe(true)
    expect(edit.editError.value).toBe('forbidden')
    expect(edit.isEditSaving.value).toBe(false)
  })

  it('sends the maximum job duration only once it changed, null giving it back to the user setting', async () => {
    const onDurationSaved = vi.fn()
    const edit = mountEdit(nyxProject('in_progress', 'owner', { maxJobDurationDays: 7 }), onDurationSaved)
    edit.openEditModal()
    await edit.handleEditSave()
    expect(sentPatch()).not.toHaveProperty('maxJobDurationDays')
    expect(onDurationSaved).not.toHaveBeenCalled()

    vi.mocked(apiRequest).mockClear()
    edit.openEditModal()
    edit.editForm.value.maxJobDurationDays = null
    await edit.handleEditSave()

    expect(sentPatch()).toHaveProperty('maxJobDurationDays', null)
    expect(onDurationSaved).toHaveBeenCalledOnce()
  })

  it('sends the raw material safety margin only once it changed and refreshes the plan, null giving it back to the account default', async () => {
    const onPlanSettingSaved = vi.fn()
    const edit = mountEdit(nyxProject('in_progress', 'owner', { rawMaterialSafetyMarginPercent: 10 }), onPlanSettingSaved)
    edit.openEditModal()
    expect(edit.editForm.value.rawMaterialSafetyMarginPercent).toBe(10)
    await edit.handleEditSave()
    expect(sentPatch()).not.toHaveProperty('rawMaterialSafetyMarginPercent')
    expect(onPlanSettingSaved).not.toHaveBeenCalled()

    vi.mocked(apiRequest).mockClear()
    edit.openEditModal()
    edit.editForm.value.rawMaterialSafetyMarginPercent = null
    await edit.handleEditSave()

    expect(sentPatch()).toHaveProperty('rawMaterialSafetyMarginPercent', null)
    expect(onPlanSettingSaved).toHaveBeenCalledOnce()
  })

  it('sends the fixed runs option only once it changed and refreshes the plan', async () => {
    const onPlanSettingSaved = vi.fn()
    const edit = mountEdit(nyxProject('in_progress', 'owner', { fixedRuns: false }), onPlanSettingSaved)
    edit.openEditModal()
    await edit.handleEditSave()
    expect(sentPatch()).not.toHaveProperty('fixedRuns')

    vi.mocked(apiRequest).mockClear()
    edit.openEditModal()
    edit.editForm.value.fixedRuns = true
    await edit.handleEditSave()

    expect(sentPatch()).toHaveProperty('fixedRuns', true)
    expect(onPlanSettingSaved).toHaveBeenCalledOnce()
  })
})
