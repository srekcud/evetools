import { freeSlotFillOf } from '@/utils/freeSlotFill'
import type { FreeSlotEntry, SlotTrackerCharacter } from '@/stores/industry/types'
import { AZBEL_PLACE, placedAction } from '../todoPlaceFixtures'

function character(name: string, slots: Partial<SlotTrackerCharacter['slots']> = {}, freeSlots: FreeSlotEntry[] = []): SlotTrackerCharacter {
  return {
    characterId: name.length,
    characterName: name,
    isMain: false,
    slots: {
      manufacturing: { used: 5, max: 5 },
      reaction: { used: 5, max: 5 },
      science: { used: 5, max: 5 },
      ...slots,
    },
    skillsUnknown: false,
    jobsStale: false,
    jobs: [],
    freeSlots,
  }
}

function launch(id: string, jobs: { characterName: string | null; runs: number; count: number }[], projectName = 'Project') {
  return placedAction({ id, code: 'launch_job', place: AZBEL_PLACE, typeId: 11_176, typeName: 'Nomad', quantity: 10, projectId: `p-${id}`, projectName, jobs })
}

describe('freeSlotFillOf', () => {
  it('lists a character with free slots and the launches spread to them', () => {
    const fill = freeSlotFillOf(
      [character('Alpha', { manufacturing: { used: 2, max: 5 } })],
      [launch('a', [{ characterName: 'Alpha', runs: 5, count: 1 }]), launch('b', [{ characterName: 'Alpha', runs: 2, count: 2 }])],
    )

    expect(fill.characters).toHaveLength(1)
    const [alpha] = fill.characters
    expect(alpha.characterName).toBe('Alpha')
    expect(alpha.free).toEqual({ manufacturing: 3, reaction: 0, science: 0 })
    expect(alpha.lines.map(line => line.action.projectId)).toEqual(['p-a', 'p-b'])
    expect(alpha.lines).toHaveLength(2)
    expect(alpha.lines[1].split?.groups).toEqual([{ count: 2, runs: 2 }])
    expect(alpha.assignedJobCount).toBe(3)
    expect(alpha.overbooked).toBe(false)
  })

  it('does not list a character without a free slot', () => {
    const fill = freeSlotFillOf([character('Alpha')], [launch('a', [{ characterName: 'Alpha', runs: 5, count: 1 }])])

    expect(fill.characters).toEqual([])
  })

  it('does not list a character whose skills are unknown', () => {
    const fill = freeSlotFillOf([character('Alpha', { manufacturing: { used: 0, max: null } })], [])

    expect(fill.characters).toEqual([])
  })

  it('keeps an unknown slot kind unknown, never zero', () => {
    const [alpha] = freeSlotFillOf([character('Alpha', { manufacturing: { used: 1, max: 3 }, reaction: { used: 0, max: null } })], []).characters

    expect(alpha.free).toEqual({ manufacturing: 2, reaction: null, science: 0 })
  })

  it('warns when more jobs are spread to a character than free manufacturing and reaction slots', () => {
    const [bravo] = freeSlotFillOf(
      [character('Bravo', { manufacturing: { used: 4, max: 5 }, reaction: { used: 4, max: 5 } })],
      [launch('a', [{ characterName: 'Bravo', runs: 5, count: 3 }])],
    ).characters

    expect(bravo.assignedJobCount).toBe(3)
    expect(bravo.freeJobSlotCount).toBe(2)
    expect(bravo.overbooked).toBe(true)
  })

  it('counts the jobs of a character over several projects', () => {
    const [alpha] = freeSlotFillOf(
      [character('Alpha', { manufacturing: { used: 3, max: 5 } })],
      [launch('a', [{ characterName: 'Alpha', runs: 5, count: 1 }]), launch('b', [{ characterName: 'Alpha', runs: 5, count: 2 }])],
    ).characters

    expect(alpha.assignedJobCount).toBe(3)
    expect(alpha.overbooked).toBe(true)
  })

  it('only keeps the jobs of the character in a launch spread over several characters', () => {
    const [alpha] = freeSlotFillOf(
      [character('Alpha', { manufacturing: { used: 0, max: 5 } })],
      [launch('a', [{ characterName: 'Alpha', runs: 5, count: 1 }, { characterName: 'Bravo', runs: 5, count: 4 }])],
    ).characters

    expect(alpha.assignedJobCount).toBe(1)
    expect(alpha.lines[0].split?.groups).toEqual([{ count: 1, runs: 5 }])
  })

  it('carries the suggestions of the slot tracker', () => {
    const suggestion: FreeSlotEntry = { activityType: 'science', count: 2, suggestion: { typeId: 12_005, typeName: 'Ishtar', reason: null, project: null, runs: 77 } }
    const [delta] = freeSlotFillOf([character('Delta', { science: { used: 3, max: 5 } }, [suggestion])], []).characters

    expect(delta.suggestions).toEqual([suggestion])
    expect(delta.free.science).toBe(2)
  })

  it('puts the launches without any character apart', () => {
    const fill = freeSlotFillOf(
      [character('Alpha', { manufacturing: { used: 0, max: 5 } })],
      [launch('a', []), launch('b', [{ characterName: null, runs: 5, count: 1 }]), launch('c', [{ characterName: 'Alpha', runs: 5, count: 1 }])],
    )

    expect(fill.unassigned.map(action => action.projectId)).toEqual(['p-a', 'p-b'])
  })

  it('ignores the actions that are not a launch', () => {
    const buy = placedAction({ id: 'x', code: 'source_material', place: AZBEL_PLACE, typeId: 34, quantity: 5 })

    expect(freeSlotFillOf([character('Alpha', { manufacturing: { used: 0, max: 5 } })], [buy]).unassigned).toEqual([])
  })
})
