import { allCheckKeys, assignStockTransfers, buildLoadingPlan, summarizeCompanion, type TransferAssignment } from '@/utils/planetaryCompanion'
import { planStockTransfers, type SupplyHolders, type SupplyLaunchpad } from '@/utils/planetarySupply'
import { CONSUMER_ELECTRONICS, WATER, feedOf } from '../planetarySupplyFixtures'
import {
  ALPHA,
  BRAVO,
  CARL,
  HOLD,
  MIXED_VOLUME_X_PER_UNIT,
  TRANSFER_DAYS,
  X,
  Y,
  alphaFirstLaunchpad,
  bravoLaunchpad,
  holdersOf,
  knownHolder,
  mixedVolumeLaunchpad,
  referenceHolders,
  transferLaunchpads,
  unknownHolder,
} from '../planetarySupplyTransferFixtures'

const COOLANT_VOLUME_PER_UNIT = 0.5
const ELECTRONICS_VOLUME_PER_UNIT = 1.5
const WATER_VOLUME_PER_UNIT = 0.25

function assignmentOf(launchpads: SupplyLaunchpad[], holders: SupplyHolders): TransferAssignment {
  return assignStockTransfers(planStockTransfers(launchpads, TRANSFER_DAYS, holders))
}

function donorsOf(assignment: TransferAssignment) {
  return assignment.donors.map(donor => ({
    donor: donor.characterName,
    totalQuantity: donor.totalQuantity,
    totalM3: donor.totalM3,
    recipients: donor.recipients.map(recipient => ({
      recipient: recipient.characterName,
      totalM3: recipient.totalM3,
      lines: recipient.lines.map(line => [line.typeName, line.quantity, line.volumeM3]),
    })),
  }))
}

function shortfallsOf(assignment: TransferAssignment) {
  return assignment.shortfalls.map(shortfall => [shortfall.recipientName, shortfall.typeName, shortfall.quantity, shortfall.volumeM3])
}

describe('assignStockTransfers ordering and keys', () => {
  it('orders donors by quantity then name, recipients by name and lines by type name even when the types and recipients are reached in another order, and gives every line its own check key', () => {
    const launchpads = [
      alphaFirstLaunchpad({
        feeds: [
          feedOf(CONSUMER_ELECTRONICS, { dailyRate: 17.5, volumePerUnit: ELECTRONICS_VOLUME_PER_UNIT }),
          feedOf(WATER, { dailyRate: 22.5, volumePerUnit: WATER_VOLUME_PER_UNIT }),
        ],
      }),
      bravoLaunchpad({
        feeds: [
          feedOf(X, { dailyRate: 62.5, volumePerUnit: COOLANT_VOLUME_PER_UNIT }),
          feedOf(CONSUMER_ELECTRONICS, { dailyRate: 17.5, volumePerUnit: ELECTRONICS_VOLUME_PER_UNIT }),
        ],
      }),
    ]
    const holders = holdersOf([
      knownHolder(ALPHA, []),
      knownHolder(BRAVO, []),
      knownHolder(CARL, [{ typeId: X, quantity: 100 }, { typeId: CONSUMER_ELECTRONICS, quantity: 500 }]),
      knownHolder(HOLD, [{ typeId: X, quantity: 150 }, { typeId: WATER, quantity: 500 }]),
    ])

    const assignment = assignmentOf(launchpads, holders)

    expect(donorsOf(assignment)).toEqual([
      {
        donor: 'Carl',
        totalQuantity: 240,
        totalM3: 260,
        recipients: [
          { recipient: 'Alpha', totalM3: 105, lines: [['Consumer Electronics', 70, 105]] },
          { recipient: 'Bravo', totalM3: 155, lines: [['Consumer Electronics', 70, 105], ['Coolant', 100, 50]] },
        ],
      },
      {
        donor: 'Hold',
        totalQuantity: 240,
        totalM3: 97.5,
        recipients: [
          { recipient: 'Alpha', totalM3: 22.5, lines: [['Water', 90, 22.5]] },
          { recipient: 'Bravo', totalM3: 75, lines: [['Coolant', 150, 75]] },
        ],
      },
    ])
    expect(assignment.shortfalls).toEqual([])

    const characters = buildLoadingPlan({ launchpads, days: TRANSFER_DAYS, roundingStep: 0, pendingOutputs: [] })
    const keys = allCheckKeys(assignment, characters)
    const transferKeys = assignment.donors.flatMap(donor => donor.recipients.flatMap(recipient => recipient.lines.map(line => line.checkKey)))
    expect(transferKeys).toHaveLength(5)
    expect(new Set(transferKeys).size).toBe(5)
    expect(new Set(keys).size).toBe(7)
    const carlToAlpha = assignment.donors[0].recipients[0].lines[0].checkKey
    expect(carlToAlpha).not.toBe(assignment.donors[0].recipients[1].lines[0].checkKey)
    expect(summarizeCompanion(assignment, characters, new Set([carlToAlpha]))).toMatchObject({
      transfersTotal: 5,
      transfersDone: 1,
      launchpadsTotal: 2,
      launchpadsLoaded: 0,
    })
  })
})

describe('assignStockTransfers coverage', () => {
  it('stops at a holder drained to the exact unit without a zero line, chains two holders over a partial rest, prices each type at its own volume and keeps the exact rest as shortfall', () => {
    const launchpads = [
      mixedVolumeLaunchpad(),
      bravoLaunchpad({ feeds: [feedOf(X, { dailyRate: 50, volumePerUnit: MIXED_VOLUME_X_PER_UNIT })] }),
    ]
    const holders = holdersOf([
      knownHolder(ALPHA, []),
      knownHolder(BRAVO, []),
      knownHolder(CARL, [{ typeId: X, quantity: 500 }, { typeId: Y, quantity: 150 }]),
      knownHolder(HOLD, [{ typeId: X, quantity: 1000 }, { typeId: Y, quantity: 100 }]),
    ])

    const assignment = assignmentOf(launchpads, holders)

    expect(donorsOf(assignment)).toEqual([
      {
        donor: 'Hold',
        totalQuantity: 1100,
        totalM3: 800,
        recipients: [{ recipient: 'Alpha', totalM3: 800, lines: [['Coolant', 1000, 750], ['Mechanical Parts', 100, 50]] }],
      },
      {
        donor: 'Carl',
        totalQuantity: 350,
        totalM3: 225,
        recipients: [
          { recipient: 'Alpha', totalM3: 75, lines: [['Mechanical Parts', 150, 75]] },
          { recipient: 'Bravo', totalM3: 150, lines: [['Coolant', 200, 150]] },
        ],
      },
    ])
    expect(shortfallsOf(assignment)).toEqual([['Alpha', 'Mechanical Parts', 250, 125]])
  })

  it('lists every recipient as unknown and assigns nothing when the home location is not set, and keeps the one shortfall of a recipient whose neighbour is unknown (A3)', () => {
    const unsetHome = assignmentOf(transferLaunchpads(), holdersOf(referenceHolders().characters, null))

    expect(unsetHome.donors).toEqual([])
    expect(unsetHome.shortfalls).toEqual([])
    expect(unsetHome.unknownRecipients).toEqual([{ ...ALPHA }, { ...BRAVO }])
    expect(unsetHome.unknownHolders).toEqual([])

    const unknownNeighbour = assignmentOf(transferLaunchpads(), holdersOf([
      knownHolder(ALPHA, [{ typeId: X, quantity: 300 }]),
      unknownHolder(BRAVO, 'assets_never_read'),
      knownHolder(HOLD, [{ typeId: X, quantity: 3000 }, { typeId: Y, quantity: 100 }]),
    ]))

    expect(shortfallsOf(unknownNeighbour)).toEqual([['Alpha', 'Mechanical Parts', null, null]])
    expect(unknownNeighbour.unknownRecipients).toEqual([{ ...BRAVO }])
  })
})
