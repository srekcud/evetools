import {
  isValidSupplyDays,
  planLaunchpadRefill,
  type StockTransferPlan,
  type SupplyFeed,
  type SupplyHolderUnknownReason,
  type SupplyLaunchpad,
} from '@/utils/planetarySupply'
import type { PendingOutput } from '@/utils/planetaryPickup'

export interface AssignedTransferLine {
  checkKey: string
  typeId: number
  typeName: string | null
  quantity: number
  volumeM3: number | null
}

export interface AssignedRecipient {
  characterId: number
  characterName: string
  totalM3: number | null
  lines: AssignedTransferLine[]
}

export interface TransferDonor {
  characterId: number
  characterName: string
  totalQuantity: number
  totalM3: number | null
  recipients: AssignedRecipient[]
}

export interface TransferShortfall {
  typeId: number
  typeName: string | null
  recipientId: number
  recipientName: string
  quantity: number | null
  volumeM3: number | null
}

export interface UnknownTransferRecipient {
  characterId: number
  characterName: string
}

export interface UnknownTransferHolder {
  characterId: number
  characterName: string
  reason: SupplyHolderUnknownReason | null
}

export interface TransferAssignment {
  donors: TransferDonor[]
  shortfalls: TransferShortfall[]
  unknownRecipients: UnknownTransferRecipient[]
  unknownHolders: UnknownTransferHolder[]
}

export interface LoadingLine {
  typeId: number
  typeName: string | null
  quantity: number
  volumeM3: number
}

export interface LoadingPickup {
  typeId: number
  typeName: string | null
  quantity: number | null
  volumeM3: number | null
}

export interface LoadingCard {
  checkKey: string
  pinId: number
  launchpadTypeName: string | null
  status: 'known' | 'unknown'
  lines: LoadingLine[]
  bringM3: number | null
  fillVolumeM3: number | null
  capacityM3: number | null
  autonomyDays: number | null
  limited: boolean
  copyLines: { typeName: string; quantity: number }[]
  unnamedTypeIds: number[]
  pickups: LoadingPickup[]
}

export interface LoadingPlanet {
  colonyId: string | null
  planetId: number
  planetName: string | null
  cards: LoadingCard[]
}

export interface LoadingCharacter {
  characterId: number
  characterName: string
  planets: LoadingPlanet[]
}

export interface CompanionSummary {
  transfersTotal: number
  transfersDone: number
  launchpadsTotal: number
  launchpadsLoaded: number
  remainingM3: number
  unknownLaunchpadCount: number
}

const TRANSFER_KEY_PREFIX = 'transfer'
const CARD_KEY_PREFIX = 'card'

interface HolderBalance {
  characterId: number
  characterName: string
  left: number
}

function compareNames(first: string | null, second: string | null): number {
  if (first === null) return second === null ? 0 : 1
  if (second === null) return -1
  return first.localeCompare(second)
}

function sumOrNull(values: readonly (number | null)[]): number | null {
  let sum = 0
  for (const value of values) {
    if (value === null) return null
    sum += value
  }
  return sum
}

function transferKeyOf(donorId: number, recipientId: number, typeId: number, quantity: number): string {
  return `${TRANSFER_KEY_PREFIX}:${donorId}:${recipientId}:${typeId}:${quantity}`
}

interface RecipientAccumulator {
  characterId: number
  characterName: string
  lines: AssignedTransferLine[]
}

interface DonorAccumulator {
  characterId: number
  characterName: string
  recipients: Map<number, RecipientAccumulator>
}

function recipientOf(accumulator: RecipientAccumulator): AssignedRecipient {
  const lines = [...accumulator.lines].sort((first, second) => compareNames(first.typeName, second.typeName) || first.typeId - second.typeId)
  return {
    characterId: accumulator.characterId,
    characterName: accumulator.characterName,
    totalM3: sumOrNull(lines.map(line => line.volumeM3)),
    lines,
  }
}

function donorOf(accumulator: DonorAccumulator): TransferDonor {
  const recipients = [...accumulator.recipients.values()]
    .map(recipientOf)
    .sort((first, second) => compareNames(first.characterName, second.characterName))
  return {
    characterId: accumulator.characterId,
    characterName: accumulator.characterName,
    totalQuantity: recipients.reduce((sum, recipient) => sum + recipient.lines.reduce((lineSum, line) => lineSum + line.quantity, 0), 0),
    totalM3: sumOrNull(recipients.map(recipient => recipient.totalM3)),
    recipients,
  }
}

export function assignStockTransfers(plan: StockTransferPlan): TransferAssignment {
  const donors = new Map<number, DonorAccumulator>()
  const shortfalls: TransferShortfall[] = []
  const unknownHolders = new Map<number, UnknownTransferHolder>()

  const unknownRecipients = plan.recipients
    .filter(recipient => recipient.lines.some(line => line.transfer === null))
    .map(recipient => ({ characterId: recipient.characterId, characterName: recipient.characterName }))

  function give(holder: HolderBalance, recipient: { characterId: number; characterName: string }, line: AssignedTransferLine): void {
    const donor = donors.get(holder.characterId) ?? { characterId: holder.characterId, characterName: holder.characterName, recipients: new Map() }
    const received = donor.recipients.get(recipient.characterId) ?? { ...recipient, lines: [] }
    received.lines.push(line)
    donor.recipients.set(recipient.characterId, received)
    donors.set(holder.characterId, donor)
  }

  plan.types.forEach(type => {
    const balances: HolderBalance[] = []
    type.holders.forEach(holder => {
      if (holder.available === null) {
        if (!unknownHolders.has(holder.characterId)) {
          unknownHolders.set(holder.characterId, { characterId: holder.characterId, characterName: holder.characterName, reason: holder.unknownReason })
        }
        return
      }
      balances.push({ characterId: holder.characterId, characterName: holder.characterName, left: holder.available })
    })

    plan.recipients.forEach(recipient => {
      const line = recipient.lines.find(candidate => candidate.typeId === type.typeId)
      if (line === undefined || line.transfer === null || line.transfer === 0) return

      const volumePerUnit = line.volumeM3 === null ? null : line.volumeM3 / line.transfer
      const volumeOf = (quantity: number): number | null => (volumePerUnit === null ? null : quantity * volumePerUnit)
      let remaining = line.transfer

      for (const balance of balances) {
        if (remaining === 0) break
        const given = Math.min(balance.left, remaining)
        if (given === 0) continue
        balance.left -= given
        remaining -= given
        give(balance, recipient, {
          checkKey: transferKeyOf(balance.characterId, recipient.characterId, type.typeId, given),
          typeId: type.typeId,
          typeName: type.typeName,
          quantity: given,
          volumeM3: volumeOf(given),
        })
      }

      if (remaining === 0) return
      const quantity = type.shortfall === null ? null : remaining
      shortfalls.push({
        typeId: type.typeId,
        typeName: type.typeName,
        recipientId: recipient.characterId,
        recipientName: recipient.characterName,
        quantity,
        volumeM3: quantity === null ? null : volumeOf(quantity),
      })
    })
  })

  return {
    donors: [...donors.values()].map(donorOf).sort((first, second) => second.totalQuantity - first.totalQuantity || compareNames(first.characterName, second.characterName)),
    shortfalls: shortfalls.sort((first, second) => compareNames(first.recipientName, second.recipientName) || compareNames(first.typeName, second.typeName) || first.typeId - second.typeId),
    unknownRecipients,
    unknownHolders: [...unknownHolders.values()].sort((first, second) => compareNames(first.characterName, second.characterName)),
  }
}

function volumePerUnitOf(feeds: readonly SupplyFeed[], typeId: number): number {
  const volumePerUnit = feeds.find(feed => feed.typeId === typeId)?.volumePerUnit
  if (volumePerUnit === undefined || volumePerUnit === null) throw new Error(`Missing volume for type ${typeId} on a known launchpad`)
  return volumePerUnit
}

function loadingLinesOf(launchpad: SupplyLaunchpad, refillLines: readonly { typeId: number; quantity: number }[]): LoadingLine[] {
  return refillLines
    .map(line => ({
      typeId: line.typeId,
      typeName: launchpad.feeds.find(feed => feed.typeId === line.typeId)?.typeName ?? null,
      quantity: line.quantity,
      volumeM3: line.quantity * volumePerUnitOf(launchpad.feeds, line.typeId),
    }))
    .sort((first, second) => compareNames(first.typeName, second.typeName) || first.typeId - second.typeId)
}

function cardKeyOf(pinId: number, lines: readonly LoadingLine[]): string {
  const quantities = [...lines]
    .sort((first, second) => first.typeId - second.typeId)
    .map(line => `${line.typeId}x${line.quantity}`)
  return `${CARD_KEY_PREFIX}:${pinId}:${quantities.join(',')}`
}

function pickupsOf(outputs: readonly PendingOutput[]): LoadingPickup[] {
  return outputs
    .map(output => ({ typeId: output.typeId, typeName: output.typeName, quantity: output.quantity, volumeM3: output.volumeM3 }))
    .sort((first, second) => compareNames(first.typeName, second.typeName) || first.typeId - second.typeId)
}

function cardOf(launchpad: SupplyLaunchpad, days: number, roundingStep: number, pickups: LoadingPickup[]): LoadingCard {
  const refill = planLaunchpadRefill(launchpad, days, roundingStep)
  const lines = refill.status === 'known' ? loadingLinesOf(launchpad, refill.lines) : []
  const positiveLines = lines.filter(line => line.quantity > 0)
  return {
    checkKey: cardKeyOf(launchpad.pinId, lines),
    pinId: launchpad.pinId,
    launchpadTypeName: launchpad.typeName,
    status: refill.status,
    lines,
    bringM3: refill.bringM3,
    fillVolumeM3: refill.fillVolumeM3,
    capacityM3: refill.capacityM3,
    autonomyDays: refill.autonomyDays,
    limited: refill.limited,
    copyLines: positiveLines.flatMap(line => (line.typeName === null ? [] : [{ typeName: line.typeName, quantity: line.quantity }])),
    unnamedTypeIds: positiveLines.filter(line => line.typeName === null).map(line => line.typeId),
    pickups,
  }
}

export function buildLoadingPlan(input: {
  launchpads: readonly SupplyLaunchpad[]
  days: number
  roundingStep: number
  pendingOutputs: readonly PendingOutput[]
}): LoadingCharacter[] {
  if (!isValidSupplyDays(input.days)) return []

  const fed = input.launchpads.filter(launchpad => launchpad.feeds.length > 0)
  const pickupOwnerByColony = new Map<string, number>()
  fed.forEach(launchpad => {
    if (launchpad.colonyId === null) return
    const owner = pickupOwnerByColony.get(launchpad.colonyId)
    if (owner === undefined || launchpad.pinId < owner) pickupOwnerByColony.set(launchpad.colonyId, launchpad.pinId)
  })

  function pickupsFor(launchpad: SupplyLaunchpad): LoadingPickup[] {
    if (launchpad.colonyId === null || pickupOwnerByColony.get(launchpad.colonyId) !== launchpad.pinId) return []
    return pickupsOf(input.pendingOutputs.filter(output => output.colonyId === launchpad.colonyId))
  }

  const byCharacter = new Map<number, SupplyLaunchpad[]>()
  fed.forEach(launchpad => byCharacter.set(launchpad.characterId, [...(byCharacter.get(launchpad.characterId) ?? []), launchpad]))

  return [...byCharacter.values()]
    .map(characterLaunchpads => {
      const byPlanet = new Map<number, SupplyLaunchpad[]>()
      characterLaunchpads.forEach(launchpad => byPlanet.set(launchpad.planetId, [...(byPlanet.get(launchpad.planetId) ?? []), launchpad]))
      const planets = [...byPlanet.values()]
        .map(planetLaunchpads => {
          const ordered = [...planetLaunchpads].sort((first, second) => first.pinId - second.pinId)
          return {
            colonyId: ordered[0].colonyId,
            planetId: ordered[0].planetId,
            planetName: ordered[0].planetName,
            cards: ordered.map(launchpad => cardOf(launchpad, input.days, input.roundingStep, pickupsFor(launchpad))),
          }
        })
        .sort((first, second) => compareNames(first.planetName, second.planetName) || first.planetId - second.planetId)
      return { characterId: characterLaunchpads[0].characterId, characterName: characterLaunchpads[0].characterName, planets }
    })
    .sort((first, second) => compareNames(first.characterName, second.characterName))
}

function allCards(characters: readonly LoadingCharacter[]): LoadingCard[] {
  return characters.flatMap(character => character.planets.flatMap(planet => planet.cards))
}

function allTransferLines(assignment: TransferAssignment): AssignedTransferLine[] {
  return assignment.donors.flatMap(donor => donor.recipients.flatMap(recipient => recipient.lines))
}

export function allCheckKeys(assignment: TransferAssignment, characters: readonly LoadingCharacter[]): string[] {
  return [...allTransferLines(assignment).map(line => line.checkKey), ...allCards(characters).map(card => card.checkKey)]
}

export function summarizeCompanion(
  assignment: TransferAssignment,
  characters: readonly LoadingCharacter[],
  checkedKeys: ReadonlySet<string>,
): CompanionSummary {
  const lines = allTransferLines(assignment)
  const cards = allCards(characters)
  const toLoad = cards.filter(card => !checkedKeys.has(card.checkKey))
  return {
    transfersTotal: lines.length,
    transfersDone: lines.filter(line => checkedKeys.has(line.checkKey)).length,
    launchpadsTotal: cards.length,
    launchpadsLoaded: cards.length - toLoad.length,
    remainingM3: toLoad.reduce((sum, card) => (card.bringM3 === null ? sum : sum + card.bringM3), 0),
    unknownLaunchpadCount: toLoad.filter(card => card.bringM3 === null).length,
  }
}
