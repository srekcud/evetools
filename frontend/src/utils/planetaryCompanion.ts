import type {
  StockTransferPlan,
  SupplyHolderUnknownReason,
  SupplyLaunchpad,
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

export function assignStockTransfers(plan: StockTransferPlan): TransferAssignment {
  void plan
  return { donors: [], shortfalls: [], unknownRecipients: [], unknownHolders: [] }
}

export function buildLoadingPlan(input: {
  launchpads: readonly SupplyLaunchpad[]
  days: number
  roundingStep: number
  pendingOutputs: readonly PendingOutput[]
}): LoadingCharacter[] {
  void input
  return []
}

export function allCheckKeys(assignment: TransferAssignment, characters: readonly LoadingCharacter[]): string[] {
  void assignment
  void characters
  return []
}

export function summarizeCompanion(
  assignment: TransferAssignment,
  characters: readonly LoadingCharacter[],
  checkedKeys: ReadonlySet<string>,
): CompanionSummary {
  void assignment
  void characters
  void checkedKeys
  return { transfersTotal: 0, transfersDone: 0, launchpadsTotal: 0, launchpadsLoaded: 0, remainingM3: 0, unknownLaunchpadCount: 0 }
}
