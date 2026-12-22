import {
  allCheckKeys,
  buildLoadingPlan,
  summarizeCompanion,
  type AssignedTransferLine,
  type LoadingCard,
  type LoadingCharacter,
  type TransferAssignment,
} from '@/utils/planetaryCompanion'
import { DEFAULT_SUPPLY_DAYS, NO_ROUNDING_STEP, type SupplyLaunchpad } from '@/utils/planetarySupply'
import type { PendingOutput } from '@/utils/planetaryPickup'
import { coolantFromAmarr, unknownFertilizerFromAmarrVIII, waterFromAmarr } from '../planetaryPendingStockFixtures'
import { feedOf, launchpadOf, unknownCapacityLaunchpad } from '../planetarySupplyFixtures'
import {
  ALPHA,
  BRAVO,
  X,
  Y,
  alphaFirstLaunchpad,
  alphaSecondLaunchpad,
  bravoLaunchpad,
  transferFeed,
} from '../planetarySupplyTransferFixtures'

const DAYS = DEFAULT_SUPPLY_DAYS
const ALPHA_COLONY = 'colony-alpha'
const WATER_VOLUME_PER_UNIT = 0.75

function plan(launchpads: SupplyLaunchpad[], pendingOutputs: PendingOutput[] = [], days = DAYS): LoadingCharacter[] {
  return buildLoadingPlan({ launchpads, days, roundingStep: NO_ROUNDING_STEP, pendingOutputs })
}

function cardsOf(characters: LoadingCharacter[]): LoadingCard[] {
  return characters.flatMap(character => character.planets.flatMap(planet => planet.cards))
}

function pickupsOf(card: LoadingCard) {
  return [...card.pickups]
    .sort((first, second) => first.typeId - second.typeId)
    .map(pickup => [pickup.typeName, pickup.quantity, pickup.volumeM3])
}

function transferLine(checkKey: string): AssignedTransferLine {
  return { checkKey, typeId: X, typeName: 'Coolant', quantity: 100, volumeM3: 75 }
}

function cardWith(checkKey: string, pinId: number, bringM3: number | null): LoadingCard {
  return {
    checkKey,
    pinId,
    launchpadTypeName: 'Launchpad',
    status: bringM3 === null ? 'unknown' : 'known',
    lines: [],
    bringM3,
    fillVolumeM3: bringM3,
    capacityM3: bringM3 === null ? null : 10_000,
    autonomyDays: null,
    limited: false,
    copyLines: [],
    unnamedTypeIds: [],
    pickups: [],
  }
}

describe('buildLoadingPlan', () => {
  it('fills an empty launchpad of 10 000 m3 with 13 000 of each input and fits 9 880 m3 into it (A6)', () => {
    const launchpad = launchpadOf({
      feeds: [
        feedOf(X, { dailyRate: 3250, volumePerUnit: 0.38 }),
        feedOf(Y, { dailyRate: 3250, volumePerUnit: 0.38 }),
      ],
    })

    const cards = cardsOf(plan([launchpad]))

    expect(cards.map(card => ({
      launchpadTypeName: card.launchpadTypeName,
      status: card.status,
      lines: card.lines.map(line => [line.typeName, line.quantity, line.volumeM3]),
      bringM3: card.bringM3,
      fillVolumeM3: card.fillVolumeM3,
      capacityM3: card.capacityM3,
      autonomyDays: card.autonomyDays,
      limited: card.limited,
      copyLines: card.copyLines,
      unnamedTypeIds: card.unnamedTypeIds,
      pickups: card.pickups,
    }))).toEqual([{
      launchpadTypeName: 'Launchpad',
      status: 'known',
      lines: [['Coolant', 13_000, 4940], ['Mechanical Parts', 13_000, 4940]],
      bringM3: 9880,
      fillVolumeM3: 9880,
      capacityM3: 10_000,
      autonomyDays: 4,
      limited: false,
      copyLines: [{ typeName: 'Coolant', quantity: 13_000 }, { typeName: 'Mechanical Parts', quantity: 13_000 }],
      unnamedTypeIds: [],
      pickups: [],
    }])
    const keysAtFourDays = cards.map(card => card.checkKey)
    const keysAtThreeDays = cardsOf(plan([launchpad], [], 3)).map(card => card.checkKey)
    expect(keysAtThreeDays[0]).not.toBe(keysAtFourDays[0])
  })

  it('carries the pending outputs of the colony on its first launchpad only, keeps an unknown quantity unknown and ignores another colony (A7)', () => {
    const launchpads = [alphaFirstLaunchpad({ pinId: 1_105 }), alphaFirstLaunchpad()]
    const pendingOutputs = [
      waterFromAmarr({ colonyId: ALPHA_COLONY, quantity: 2400, volumePerUnit: WATER_VOLUME_PER_UNIT, volumeM3: 1800 }),
      unknownFertilizerFromAmarrVIII({ colonyId: ALPHA_COLONY }),
      coolantFromAmarr(),
    ]

    const cards = cardsOf(plan(launchpads, pendingOutputs))

    expect(cards.map(card => [card.pinId, pickupsOf(card)])).toEqual([
      [1_101, [['Fertilizer', null, null], ['Water', 2400, 1800]]],
      [1_105, []],
    ])
    expect(cardsOf(plan(launchpads, [])).map(card => card.pickups)).toEqual([[], []])
  })

  it('orders characters, planets and cards by name and pin, keeps an unnamed type out of the copy and shows an unknown capacity as unknown', () => {
    const unnamedFeed = feedOf(Y, { dailyRate: 125, volumePerUnit: 0.75, typeName: null })
    const launchpads = [
      unknownCapacityLaunchpad(),
      bravoLaunchpad(),
      alphaSecondLaunchpad({ planetId: 40_009_078 }),
      alphaFirstLaunchpad({ feeds: [transferFeed(X, 250), unnamedFeed] }),
      alphaFirstLaunchpad({ pinId: 1_100, feeds: [transferFeed(X, 20)] }),
    ]

    const characters = plan(launchpads)

    expect(characters.map(character => character.characterName)).toEqual([ALPHA.characterName, BRAVO.characterName, 'Jita Pilot'])
    expect(characters[0].planets.map(planet => [planet.planetName, planet.cards.map(card => card.pinId)])).toEqual([
      ['Alpha I', [1_100, 1_101]],
      ['Alpha II', [1_102]],
    ])
    const unnamedCard = cardsOf(characters).filter(card => card.pinId === 1_101)
    expect(unnamedCard.map(card => ({
      copyLines: card.copyLines,
      unnamedTypeIds: card.unnamedTypeIds,
      lineTypeIds: card.lines.map(line => line.typeId).sort(),
    }))).toEqual([{ copyLines: [{ typeName: 'Coolant', quantity: 1000 }], unnamedTypeIds: [Y], lineTypeIds: [X, Y] }])
    expect(cardsOf(characters).filter(card => card.pinId === 3_003).map(card => ({
      status: card.status,
      lines: card.lines,
      bringM3: card.bringM3,
      fillVolumeM3: card.fillVolumeM3,
      capacityM3: card.capacityM3,
      autonomyDays: card.autonomyDays,
      copyLines: card.copyLines,
    }))).toEqual([{ status: 'unknown', lines: [], bringM3: null, fillVolumeM3: null, capacityM3: null, autonomyDays: null, copyLines: [] }])
  })
})

describe('summarizeCompanion and allCheckKeys', () => {
  it('counts transfers and launchpads, sums the m3 left on the known launchpads still to load and counts the unknown ones apart', () => {
    const assignment: TransferAssignment = {
      donors: [{
        characterId: 1,
        characterName: 'Hold',
        totalQuantity: 300,
        totalM3: 225,
        recipients: [
          { characterId: 2, characterName: 'Alpha', totalM3: 150, lines: [transferLine('transfer-1'), transferLine('transfer-2')] },
          { characterId: 3, characterName: 'Bravo', totalM3: 75, lines: [transferLine('transfer-3')] },
        ],
      }],
      shortfalls: [],
      unknownRecipients: [],
      unknownHolders: [],
    }
    const characters: LoadingCharacter[] = [{
      characterId: 2,
      characterName: 'Alpha',
      planets: [{
        colonyId: ALPHA_COLONY,
        planetId: 40_009_077,
        planetName: 'Alpha I',
        cards: [cardWith('card-500', 1_101, 500), cardWith('card-250', 1_102, 250), cardWith('card-unknown', 1_103, null)],
      }],
    }]

    expect(allCheckKeys(assignment, characters).sort()).toEqual([
      'card-250',
      'card-500',
      'card-unknown',
      'transfer-1',
      'transfer-2',
      'transfer-3',
    ])
    expect(summarizeCompanion(assignment, characters, new Set(['transfer-1', 'card-250', 'obsolete-key']))).toEqual({
      transfersTotal: 3,
      transfersDone: 1,
      launchpadsTotal: 3,
      launchpadsLoaded: 1,
      remainingM3: 500,
      unknownLaunchpadCount: 1,
    })
    expect(summarizeCompanion(assignment, characters, new Set(['card-unknown'])).launchpadsLoaded).toBe(1)
  })
})
