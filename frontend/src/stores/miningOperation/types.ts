export type MiningOperationStatus = 'planned' | 'in_progress' | 'closing' | 'shares' | 'settled' | 'completed'
export type MiningOperationVisibility = 'private' | 'corporation'
export type MiningSplitMode = 'value_prorata' | 'each_for_themselves'
export type MiningOperationMemberRole = 'owner' | 'admin' | 'member'
export type MiningOperationMemberStatus = 'pending' | 'accepted' | 'removed'
export type MiningCharacterEligibility = 'eligible' | 'reconnect_required' | 'in_another_operation'
export type MiningValuationForm = 'raw' | 'compressed' | 'reprocessed'
export type MiningValuationMarket = 'jita' | 'structure'
export type MiningValuationSide = 'buy' | 'sell'
export type MiningCompressorKind = 'asteroid' | 'gas' | 'ice' | 'mercoxit' | 'moon'
export type MiningCompressionStatus = 'on_site' | 'no_hull_compressor' | 'not_mounted' | 'unknown_ore_kind' | 'no_boost_ship'
export type MiningShareBlocker = 'not_closing' | 'each_for_themselves' | 'quantities_not_known' | 'prices_missing' | 'booster_missing' | 'fleet_storage_recipient_missing' | 'fleet_storage_exceeds_mined'

export interface MiningValuationSettings {
  valuationForm: MiningValuationForm
  valuationMarket: MiningValuationMarket
  valuationSide: MiningValuationSide
  structureId: number | null
  structureName: string | null
  reprocessYield: number | null
  boosterCutPercent: number
  corporationCutPercent: number
  boosterMemberId: string | null
  boosterCharacterName: string | null
  boostShipTypeId: number | null
  mountedCompressorKinds: MiningCompressorKind[]
}

export interface MiningBoostShipOption {
  typeId: number
  name: string
  compressors: { kind: MiningCompressorKind; typeId: number; name: string }[]
}

export interface MiningCompression {
  boostShipTypeId: number | null
  boostShipName: string | null
  mountedCompressors: { kind: MiningCompressorKind; typeId: number; typeName: string }[]
  types: { typeId: number; compressible: boolean | null; status: MiningCompressionStatus }[]
  gaps: { noHull: MiningCompressorKind[]; notMounted: MiningCompressorKind[] }
}

export type MiningInvitationValuationSettings = Omit<MiningValuationSettings, 'boosterMemberId'>

export type UpdateMiningValuationInput = Partial<Omit<MiningValuationSettings, 'boosterCharacterName'>>

export type MiningSeasonPeriod = '30d' | '90d' | 'all'

export interface MiningSeasonPlayer {
  name: string
  operationsCount: number
  minutes: number
  minedValue: number | null
  hasUnknownValue: boolean
}

export interface MiningSeasonShip {
  shipTypeId: number
  shipName: string | null
  charactersCount: number
  minutes: number
  minedValue: number | null
  iskPerHour: number | null
  isBooster: boolean
}

export type MiningSeasonUnknownSiteReason = 'fewScans' | 'noPrice'

export interface MiningSeasonUnknownSite {
  label: string
  reason: MiningSeasonUnknownSiteReason
}

export interface MiningSeasonBestSite {
  label: string
  iskPerHour: number
  observedSeconds: number
}

export interface MiningSeasonSystemSites {
  solarSystemId: number
  solarSystemName: string | null
  sitesCount: number
  bestSite: MiningSeasonBestSite | null
  unknownSites: MiningSeasonUnknownSite[]
}

export interface MiningSeason {
  period: MiningSeasonPeriod
  operationsCount: number
  unknownValueOperationsCount: number
  knownValue: number | null
  knownOperationMinutes: number
  playedMinutes: number
  iskPerHour: number | null
  players: MiningSeasonPlayer[]
  ships: MiningSeasonShip[]
  unknownShipCharactersCount: number
  sitesBySystem: MiningSeasonSystemSites[]
  sitesWithoutSystemCount: number
}

export interface MiningArchiveSummary {
  archivedAt: string
  archivedByName: string | null
  totalValue: number | null
  myMinedValue: number | null
  myShare: number | null
  paymentsCount: number
  paidPaymentsCount: number
}

export type MiningPaymentKind = 'booster_cut' | 'corporation_cut' | 'collected_corporation_cut' | 'fleet_storage_share'

export type MiningFleetStorageDelivery = 'none' | 'all' | 'partial'

export interface MiningFleetStorageQuantity {
  typeId: number
  typeName: string | null
  quantity: number
}

export interface MiningFleetStorageDeclaration {
  memberId: string
  characterName: string | null
  delivery: MiningFleetStorageDelivery
  quantities: MiningFleetStorageQuantity[]
  canDeclare: boolean
}

export interface MiningFleetStorage {
  operationId: string
  available: boolean
  editable: boolean
  recipientMemberId: string | null
  recipientName: string | null
  containerName: string | null
  declarations: MiningFleetStorageDeclaration[]
}

export interface UpdateMiningFleetStorageInput {
  recipientMemberId?: string | null
  containerName?: string | null
}

export interface DeclareMiningFleetStorageInput {
  delivery: MiningFleetStorageDelivery
  quantities?: { typeId: number; quantity: number }[]
}

export type MiningFleetStorageCheck = 'verified' | 'short' | 'unknown' | 'nothing_delivered'

export type MiningFleetStorageUnknownReason =
  | 'operation_not_ended'
  | 'operation_archived'
  | 'no_container_name'
  | 'no_corporation'
  | 'not_corporation_member'
  | 'corporation_assets_not_synced'
  | 'no_visible_division'
  | 'assets_synced_before_end'
  | 'container_not_found'
  | 'delivered_quantity_unknown'

export interface MiningFleetStorageVerificationLine {
  typeId: number
  typeName: string | null
  expectedQuantity: number
  foundQuantity: number | null
  missingQuantity: number | null
  status: Exclude<MiningFleetStorageCheck, 'nothing_delivered'>
}

export interface MiningFleetStorageVerification {
  operationId: string
  status: MiningFleetStorageCheck
  unknownReason: MiningFleetStorageUnknownReason | null
  containerName: string | null
  assetsReadAt: string | null
  lines: MiningFleetStorageVerificationLine[]
}

export type MiningHaulerPlanUnknownReason =
  | 'operation_not_running'
  | 'no_boost_ship'
  | 'no_fleet_storage_recipient'
  | 'no_active_site'
  | 'site_rate_unknown'
  | 'ledger_unknown'
  | 'nothing_delivered'
  | 'capacity_missing_from_sde'
  | 'volume_missing'
  | 'compression_unknown'

export interface MiningHaulerPlan {
  operationId: string
  state: 'known' | 'unknown'
  unknownReason: MiningHaulerPlanUnknownReason | null
  boostShipName: string | null
  haulerName: string | null
  emptiedAt: string | null
  originIsStart: boolean
  capacityM3: number | null
  holdCapacityM3: number | null
  share: number | null
  inflowM3PerMinute: number | null
  fillM3: number | null
  fillRatio: number | null
  fullInMinutes: number | null
  isFull: boolean | null
  transportM3PerMinute: number | null
  toMoveM3: number | null
  trips: number | null
  siteEtaAt: string | null
  rawTypeIds: number[]
  contributorNames: string[]
}

export type MiningMinersEstimateStatus = 'estimated' | 'insufficient_history'

export interface MiningMinersEstimateSite {
  label: string
  firstScanAt: string
  lifespanMinutes: number
  miners: number
  workMinerMinutes: number | null
  unknownReason: 'no_miner' | null
}

export interface MiningMinersEstimateDuration {
  miners: number
  minutes: number
  beforeDeadline: boolean
}

export interface MiningMinersEstimateType {
  typeId: number
  typeName: string | null
  status: MiningMinersEstimateStatus
  knownSiteCount: number
  workMinerMinutes: number | null
  minersNeeded: number | null
  deadline: string | null
  availableMinutes: number | null
  durations: MiningMinersEstimateDuration[]
  sites: MiningMinersEstimateSite[]
}

export interface MiningMinersEstimate {
  operationId: string
  startAt: string
  types: MiningMinersEstimateType[]
}

export interface MiningPayment {
  id: string
  position: number
  kind: MiningPaymentKind
  payerMemberId: string | null
  payerName: string | null
  beneficiaryMemberId: string | null
  beneficiaryName: string | null
  amount: number
  paid: boolean
  paidAt: string | null
  paidByName: string | null
}

export interface MiningOperationChunk {
  id: string
  moonId: number
  moonName: string | null
  structureId: number
  structureName: string | null
  chunkArrivalTime: string
}

export interface MiningOperation {
  id: string
  label: string
  plannedStartAt: string
  status: MiningOperationStatus
  visibility: MiningOperationVisibility
  splitMode: MiningSplitMode
  corporationId: number | null
  ownerCharacterName: string | null
  participantsCount: number
  charactersCount: number
  joinCode: string | null
  myRole: MiningOperationMemberRole | null
  myStatus: MiningOperationMemberStatus | null
  createdAt: string
  startedAt: string | null
  endedAt: string | null
  solarSystemId: number | null
  solarSystemName: string | null
  myDepartedAt: string | null
  valuationSettings: MiningValuationSettings
  sharesFrozenAt: string | null
  archivedAt: string | null
  archivedByName: string | null
  archiveSummary: MiningArchiveSummary | null
  fleetStorageRecipientName: string | null
  recurrenceId: string | null
  chunkId: string | null
  chunk: MiningOperationChunk | null
}

export interface MiningOperationMemberCharacter {
  id: string
  eveCharacterId: number
  name: string
}

export type MiningPresenceState = 'online' | 'afk' | 'left' | 'unknown'

export interface MiningOperationMember {
  id: string
  characterName: string | null
  corporationId: number | null
  role: MiningOperationMemberRole
  status: MiningOperationMemberStatus
  joinedAt: string
  departedAt: string | null
  presence: MiningPresenceState | null
  presenceIdleMinutes: number | null
  characters: MiningOperationMemberCharacter[]
}

export type MiningLedgerSnapshotStatus = 'scheduling' | 'waiting' | 'taken' | 'reconnect_required' | 'failed' | 'out_of_window'
export type MinedQuantityState = 'measuring' | 'known' | 'unknown'
export type MinedQuantityUnknownReason = 'reconnect_required' | 'read_failed' | 'out_of_window' | 'ledger_inconsistent' | 'no_end_snapshot'

export interface MiningLedgerSnapshot {
  status: MiningLedgerSnapshotStatus
  referenceAt: string
  readyAt: string | null
  takenAt: string | null
}

export interface MiningQuantityCorrection {
  originalQuantity: number | null
  correctedQuantity: number
  correctedByName: string | null
  correctedAt: string
}

export interface MinedTypeQuantity {
  typeId: number
  typeName: string
  quantity: number
}

export interface MiningLedgerCharacterQuantity extends MinedTypeQuantity {
  measuredQuantity: number | null
  correction: MiningQuantityCorrection | null
}

export interface MiningLedgerCharacter {
  id: string
  eveCharacterId: number
  name: string
  shipTypeId: number | null
  shipName: string | null
  state: MinedQuantityState
  unknownReason: MinedQuantityUnknownReason | null
  totalQuantity: number | null
  startSnapshot: MiningLedgerSnapshot | null
  endSnapshot: MiningLedgerSnapshot | null
  canRetry: boolean
  quantities: MiningLedgerCharacterQuantity[]
}

export interface MiningLedgerParticipant {
  memberId: string
  characterName: string | null
  departedAt: string | null
  state: MinedQuantityState
  totalQuantity: number | null
  quantities: MinedTypeQuantity[]
  characters: MiningLedgerCharacter[]
}

export interface MiningOperationLedger {
  operationId: string
  status: MiningOperationStatus
  startedAt: string | null
  endedAt: string | null
  solarSystemId: number | null
  solarSystemName: string | null
  endSnapshotsReadyAt: string | null
  endSnapshotsPending: boolean
  endSnapshotsSettled: number
  endSnapshotsTotal: number
  participants: MiningLedgerParticipant[]
  compression: MiningCompression
}

export interface MiningOperationInvitationCharacter {
  id: string
  eveCharacterId: number
  name: string
  isMain: boolean
  eligibility: MiningCharacterEligibility
  busyOperationLabel: string | null
}

export interface MiningOperationInvitation {
  code: string
  operationId: string
  label: string
  ownerCharacterName: string | null
  plannedStartAt: string
  status: MiningOperationStatus
  visibility: MiningOperationVisibility
  splitMode: MiningSplitMode
  participantsCount: number
  autoAccepted: boolean
  myRole: MiningOperationMemberRole | null
  myStatus: MiningOperationMemberStatus | null
  characters: MiningOperationInvitationCharacter[]
  valuationSettings: MiningInvitationValuationSettings
  fleetStorageRecipientName: string | null
}

export interface MiningUnitPrice {
  typeId: number
  typeName: string | null
  unitPrice: number | null
}

export interface MiningValuationCharacter {
  id: string
  name: string
  quantityState: MinedQuantityState
  totalQuantity: number | null
  minedValue: number | null
}

export interface MiningValuationParticipant {
  memberId: string | null
  characterName: string | null
  isBooster: boolean
  quantityState: MinedQuantityState | null
  totalQuantity: number | null
  minedValue: number | null
  valuePercent: number | null
  share: number | null
  roundingAdjustment: number | null
  iskPerHour: number | null
  durationSeconds: number | null
  departedAt: string | null
  characters: MiningValuationCharacter[]
  fleetStorageDelivery: MiningFleetStorageDelivery | null
  isFleetStorageRecipient: boolean
  deliveredValue: number | null
  keptValue: number | null
  fleetStorageDebt: number | null
}

export interface MiningOperationValuation {
  operationId: string
  status: MiningOperationStatus
  splitMode: MiningSplitMode
  frozen: boolean
  sharesFrozenAt: string | null
  pricesReadAt: string | null
  pricesSyncedAt: string | null
  settings: MiningValuationSettings
  unitPrices: MiningUnitPrice[]
  missingPriceTypeIds: number[]
  totalValue: number | null
  boosterCut: number | null
  corporationCut: number | null
  iskPerHour: number | null
  durationSeconds: number | null
  roundingRemainder: number | null
  boosterRoundingAdjustment: number | null
  corporationRoundingAdjustment: number | null
  participants: MiningValuationParticipant[]
  canFreeze: boolean
  freezeBlockers: MiningShareBlocker[]
  canComplete: boolean
  completionBlockers: MiningShareBlocker[] | null
  fleetStorageRecipientMemberId: string | null
  fleetStorageRecipientName: string | null
}

export type MiningOperationRecurrenceKind = 'weekly' | 'chunk'

export type MiningOperationRecurrenceInput = { kind: 'weekly' } | { kind: 'chunk'; structureId: number }

export interface MiningOperationRecurrence {
  id: string
  kind: MiningOperationRecurrenceKind
  label: string
  structureId: number | null
  structureName: string | null
  nextOccurrenceAt: string | null
  createdAt: string
}

export interface CreateMiningOperationInput {
  label: string
  plannedStartAt: string
  visibility: MiningOperationVisibility
  splitMode: MiningSplitMode
  characterIds: string[]
  recurrence?: MiningOperationRecurrenceInput
  boostShipTypeId?: number | null
  mountedCompressorKinds?: MiningCompressorKind[]
  chunkId?: string
}

export interface UpdateMiningOperationMemberInput {
  role?: 'admin' | 'member'
  status?: 'accepted'
}
