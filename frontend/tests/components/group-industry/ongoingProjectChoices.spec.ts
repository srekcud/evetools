import { ongoingProjectChoices } from '@/components/group-industry/projectChoices'
import { companionProject } from './companionFixtures'

describe('ongoingProjectChoices', () => {
  it('keeps every project that is not completed, in the given order', () => {
    const choices = ongoingProjectChoices([
      companionProject({ id: 'a', name: 'Ishtar batch', status: 'in_progress' }),
      companionProject({ id: 'b', name: 'Old batch', status: 'completed' }),
      companionProject({ id: 'c', name: 'Hammerhead batch', status: 'selling' }),
      companionProject({ id: 'd', name: 'Drafted batch', status: 'draft' }),
    ])

    expect(choices).toEqual([
      { id: 'a', name: 'Ishtar batch' },
      { id: 'c', name: 'Hammerhead batch' },
      { id: 'd', name: 'Drafted batch' },
    ])
  })

  it('names an unnamed project from its first product', () => {
    const [choice] = ongoingProjectChoices([
      companionProject({ id: 'a', name: '', items: [{ typeId: 16_227, typeName: 'Ferox', meLevel: 6, teLevel: 12, runs: 8 }] }),
    ])

    expect(choice).toEqual({ id: 'a', name: '8x Ferox' })
  })

  it('returns nothing when no projects were loaded', () => {
    expect(ongoingProjectChoices([])).toEqual([])
  })
})
