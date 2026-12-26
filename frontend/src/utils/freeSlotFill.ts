import type { PlacedAction } from '@/stores/group-industry/types'
import type { CharacterSlotUsage, FreeSlotEntry, SlotActivity, SlotTrackerCharacter } from '@/stores/industry/types'
import { launchJobSplitOf, type LaunchJobSplitRow } from '@/utils/launchJobSplit'

export interface FreeSlotFillLine {
  action: PlacedAction
  split: LaunchJobSplitRow | null
}

export interface FreeSlotFillCharacter {
  characterId: number
  characterName: string
  free: Record<SlotActivity, number | null>
  lines: FreeSlotFillLine[]
  suggestions: FreeSlotEntry[]
  assignedJobCount: number
  freeJobSlotCount: number | null
  overbooked: boolean
}

export interface FreeSlotFill {
  characters: FreeSlotFillCharacter[]
  unassigned: PlacedAction[]
}

function freeSlotsOf(usage: CharacterSlotUsage): number | null {
  return usage.max === null ? null : Math.max(usage.max - usage.used, 0)
}

function freeJobSlotCountOf(free: Record<SlotActivity, number | null>): number | null {
  return free.manufacturing === null || free.reaction === null ? null : free.manufacturing + free.reaction
}

function hasFreeSlot(free: Record<SlotActivity, number | null>): boolean {
  return Object.values(free).some(count => count !== null && count > 0)
}

function fillOf(character: SlotTrackerCharacter, launches: readonly PlacedAction[]): FreeSlotFillCharacter | null {
  const free: Record<SlotActivity, number | null> = {
    manufacturing: freeSlotsOf(character.slots.manufacturing),
    reaction: freeSlotsOf(character.slots.reaction),
    science: freeSlotsOf(character.slots.science),
  }
  if (!hasFreeSlot(free)) return null

  const lines: FreeSlotFillLine[] = []
  let assignedJobCount = 0
  for (const action of launches) {
    const split = launchJobSplitOf(action.jobs.filter(job => job.characterName === character.characterName))[0]
    if (split === undefined) continue
    lines.push({ action, split })
    assignedJobCount += split.jobCount
  }
  const freeJobSlotCount = freeJobSlotCountOf(free)
  return {
    characterId: character.characterId,
    characterName: character.characterName,
    free,
    lines,
    suggestions: character.freeSlots,
    assignedJobCount,
    freeJobSlotCount,
    overbooked: freeJobSlotCount !== null && assignedJobCount > freeJobSlotCount,
  }
}

export function freeSlotFillOf(characters: readonly SlotTrackerCharacter[], actions: readonly PlacedAction[]): FreeSlotFill {
  const launches = actions.filter(action => action.code === 'launch_job')
  return {
    characters: characters.flatMap((character) => {
      const fill = fillOf(character, launches)
      return fill === null ? [] : [fill]
    }),
    unassigned: launches.filter(action => action.jobs.every(job => job.characterName === null)),
  }
}
