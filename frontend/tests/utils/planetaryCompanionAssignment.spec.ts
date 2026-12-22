import { assignStockTransfers, type TransferAssignment } from '@/utils/planetaryCompanion'
import { planStockTransfers, type SupplyHolders, type SupplyLaunchpad } from '@/utils/planetarySupply'
import {
  ALPHA,
  BRAVO,
  CARL,
  HOLD,
  TRANSFER_DAYS,
  X,
  Y,
  alphaFirstLaunchpad,
  alphaSecondLaunchpad,
  bravoLaunchpad,
  holdersOf,
  knownHolder,
  referenceHolders,
  transferFeed,
  transferLaunchpads,
  unknownHolder,
} from '../planetarySupplyTransferFixtures'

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

describe('assignStockTransfers', () => {
  it('assigns the stock of Hold to Alpha and Bravo and leaves the missing Mechanical Parts of Alpha as a shortfall (A1)', () => {
    const assignment = assignmentOf(transferLaunchpads(), referenceHolders())

    expect(donorsOf(assignment)).toEqual([{
      donor: 'Hold',
      totalQuantity: 1400,
      totalM3: 1050,
      recipients: [
        { recipient: 'Alpha', totalM3: 750, lines: [['Coolant', 900, 675], ['Mechanical Parts', 100, 75]] },
        { recipient: 'Bravo', totalM3: 300, lines: [['Coolant', 400, 300]] },
      ],
    }])
    expect(shortfallsOf(assignment)).toEqual([['Alpha', 'Mechanical Parts', 400, 300]])
    expect(assignment.unknownRecipients).toEqual([])
    expect(assignment.unknownHolders).toEqual([])
  })

  it('serves the recipients by name from the holder with the most available stock and lists the donor who gives the most first (A2)', () => {
    const launchpads = [alphaFirstLaunchpad({ feeds: [transferFeed(X, 250)] }), alphaSecondLaunchpad(), bravoLaunchpad()]
    const holders = holdersOf([
      knownHolder(ALPHA, [{ typeId: X, quantity: 300 }]),
      knownHolder(BRAVO, []),
      knownHolder(CARL, [{ typeId: X, quantity: 500 }]),
      knownHolder(HOLD, [{ typeId: X, quantity: 1000 }]),
    ])

    const assignment = assignmentOf(launchpads, holders)

    expect(donorsOf(assignment)).toEqual([
      {
        donor: 'Hold',
        totalQuantity: 1000,
        totalM3: 750,
        recipients: [
          { recipient: 'Alpha', totalM3: 675, lines: [['Coolant', 900, 675]] },
          { recipient: 'Bravo', totalM3: 75, lines: [['Coolant', 100, 75]] },
        ],
      },
      {
        donor: 'Carl',
        totalQuantity: 300,
        totalM3: 225,
        recipients: [{ recipient: 'Bravo', totalM3: 225, lines: [['Coolant', 300, 225]] }],
      },
    ])
    expect(assignment.shortfalls).toEqual([])
  })

  it('lists a recipient whose assets were never read as unknown, keeps the other assignments and makes every shortfall unknown (A3)', () => {
    const holders = holdersOf([
      knownHolder(ALPHA, [{ typeId: X, quantity: 300 }]),
      unknownHolder(BRAVO, 'assets_never_read'),
      knownHolder(HOLD, [{ typeId: X, quantity: 3000 }, { typeId: Y, quantity: 100 }]),
    ])

    const assignment = assignmentOf(transferLaunchpads(), holders)

    expect(donorsOf(assignment)).toEqual([{
      donor: 'Hold',
      totalQuantity: 1000,
      totalM3: 750,
      recipients: [{ recipient: 'Alpha', totalM3: 750, lines: [['Coolant', 900, 675], ['Mechanical Parts', 100, 75]] }],
    }])
    expect(assignment.unknownRecipients).toEqual([{ ...BRAVO }])
    expect(assignment.unknownHolders).toEqual([{ ...BRAVO, reason: 'assets_never_read' }])
    expect(assignment.shortfalls.every(shortfall => shortfall.quantity === null && shortfall.volumeM3 === null)).toBe(true)
    expect(shortfallsOf(assignment)).toContainEqual(['Alpha', 'Mechanical Parts', null, null])
  })

  it('assigns nothing, keeps the shortfalls unknown and reports the holder with its reason when the only stock holder lacks the assets scope (A4)', () => {
    const holders = holdersOf([
      knownHolder(ALPHA, [{ typeId: X, quantity: 300 }]),
      knownHolder(BRAVO, []),
      unknownHolder(HOLD, 'missing_assets_scope'),
    ])

    const assignment = assignmentOf(transferLaunchpads(), holders)

    expect(assignment.donors).toEqual([])
    expect(shortfallsOf(assignment)).toEqual([
      ['Alpha', 'Coolant', null, null],
      ['Alpha', 'Mechanical Parts', null, null],
      ['Bravo', 'Coolant', null, null],
    ])
    expect(assignment.unknownHolders).toEqual([{ ...HOLD, reason: 'missing_assets_scope' }])
    expect(assignment.unknownRecipients).toEqual([])
  })
})
