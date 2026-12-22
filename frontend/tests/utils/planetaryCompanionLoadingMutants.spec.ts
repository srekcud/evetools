import { buildLoadingPlan, type LoadingCard, type LoadingCharacter } from '@/utils/planetaryCompanion'
import { DEFAULT_SUPPLY_DAYS, MAX_SUPPLY_DAYS, NO_ROUNDING_STEP, type SupplyLaunchpad } from '@/utils/planetarySupply'
import { CONSUMER_ELECTRONICS, WATER, feedOf } from '../planetarySupplyFixtures'
import { X, Y, alphaFirstLaunchpad, bravoLaunchpad, transferFeed } from '../planetarySupplyTransferFixtures'

const ELECTRONICS_VOLUME_PER_UNIT = 1.5

function plan(launchpads: SupplyLaunchpad[], days = DEFAULT_SUPPLY_DAYS): LoadingCharacter[] {
  return buildLoadingPlan({ launchpads, days, roundingStep: NO_ROUNDING_STEP, pendingOutputs: [] })
}

function cardsOf(characters: LoadingCharacter[]): LoadingCard[] {
  return characters.flatMap(character => character.planets.flatMap(planet => planet.cards))
}

describe('buildLoadingPlan edge cases', () => {
  it('returns nothing for an invalid duration, leaves out a launchpad without feeds and ranks a planet without a name after the named ones', () => {
    const launchpads = [alphaFirstLaunchpad()]

    expect([0, Number.NaN, -1, MAX_SUPPLY_DAYS + 1].map(days => plan(launchpads, days))).toEqual([[], [], [], []])
    expect(plan(launchpads, MAX_SUPPLY_DAYS)).toHaveLength(1)

    const characters = plan([
      alphaFirstLaunchpad({ feeds: [] }),
      bravoLaunchpad(),
      alphaFirstLaunchpad({ pinId: 1_104, planetId: 40_009_500, planetName: 'Zulu', colonyId: 'colony-zulu' }),
      alphaFirstLaunchpad({ pinId: 1_105, planetId: 40_009_100, planetName: null, colonyId: 'colony-unnamed' }),
    ])

    expect(characters.map(character => character.characterName)).toEqual(['Alpha', 'Bravo'])
    expect(characters[0].planets.map(planet => [planet.planetName, planet.cards.map(card => card.pinId)])).toEqual([
      ['Zulu', [1_104]],
      [null, [1_105]],
    ])
  })

  it('keeps a zero-quantity line out of the copy and the unnamed types, turns an unknown input volume into an unknown card and gives launchpads of the same quantities different check keys', () => {
    const zeroQuantityLaunchpad = alphaFirstLaunchpad({
      feeds: [
        transferFeed(X, 100),
        feedOf(WATER, { dailyRate: 0, volumePerUnit: 0.25 }),
        feedOf(CONSUMER_ELECTRONICS, { dailyRate: 0, volumePerUnit: ELECTRONICS_VOLUME_PER_UNIT, typeName: null }),
      ],
    })
    const unknownVolumeLaunchpad = alphaFirstLaunchpad({
      pinId: 1_110,
      planetId: 40_009_600,
      planetName: 'Unknown volume',
      colonyId: 'colony-unknown-volume',
      feeds: [feedOf(Y, { dailyRate: 125, volumePerUnit: null })],
    })

    const cards = cardsOf(plan([zeroQuantityLaunchpad, unknownVolumeLaunchpad]))

    const zeroCard = cards.find(card => card.pinId === 1_101)
    expect(zeroCard?.lines.map(line => [line.typeId, line.typeName, line.quantity, line.volumeM3])).toEqual([
      [X, 'Coolant', 400, 300],
      [WATER, 'Water', 0, 0],
      [CONSUMER_ELECTRONICS, null, 0, 0],
    ])
    expect(zeroCard?.copyLines).toEqual([{ typeName: 'Coolant', quantity: 400 }])
    expect(zeroCard?.unnamedTypeIds).toEqual([])

    const unknownCard = cards.find(card => card.pinId === 1_110)
    expect(unknownCard).toMatchObject({ status: 'unknown', lines: [], bringM3: null, copyLines: [], unnamedTypeIds: [], limited: false })

    const first = cardsOf(plan([alphaFirstLaunchpad({ pinId: 1_201, feeds: [transferFeed(X, 100)] })]))
    const second = cardsOf(plan([alphaFirstLaunchpad({ pinId: 1_202, feeds: [transferFeed(X, 100)] })]))
    const reordered = cardsOf(plan([alphaFirstLaunchpad({ pinId: 1_201, feeds: [transferFeed(Y, 50), transferFeed(X, 100)] })]))
    const inOrder = cardsOf(plan([alphaFirstLaunchpad({ pinId: 1_201, feeds: [transferFeed(X, 100), transferFeed(Y, 50)] })]))
    expect(first[0].lines.map(line => line.quantity)).toEqual(second[0].lines.map(line => line.quantity))
    expect(first[0].checkKey).not.toBe(second[0].checkKey)
    expect(reordered[0].checkKey).toBe(inOrder[0].checkKey)
  })
})
