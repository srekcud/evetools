import type { FleetDoctrineLosses, FleetDoctrineRestock } from '@/stores/industry/doctrineLosses'

export const LOSSES_PATH = '/industry/doctrine-losses'

export const LOSSES: FleetDoctrineLosses = {
  days: 7,
  hulls: [
    { hullTypeId: 587, hullName: 'Rifter', losses: 2, doctrineNames: ['Rifter wing'], inDoctrine: true },
    { hullTypeId: 2161, hullName: 'Crucifier', losses: 1, doctrineNames: [], inDoctrine: false },
  ],
  characters: [
    { characterId: 2_221_000_011, characterName: 'Aria Solberg', status: 'read', lossCount: 2 },
    { characterId: 2_221_000_012, characterName: 'Brann Holt', status: 'partial', lossCount: 1 },
    { characterId: 2_221_000_013, characterName: 'Cleo Vance', status: 'missing_scope', lossCount: null },
    { characterId: 2_221_000_014, characterName: 'Dora Kane', status: 'unavailable', lossCount: null },
  ],
}

export const LOSSES_OUTSIDE_EVERY_DOCTRINE: FleetDoctrineLosses = {
  days: 7,
  hulls: [{ hullTypeId: 2161, hullName: null, losses: 1, doctrineNames: [], inDoctrine: false }],
  characters: [{ characterId: 2_221_000_011, characterName: 'Aria Solberg', status: 'read', lossCount: 1 }],
}

export const RESTOCK: FleetDoctrineRestock = {
  days: 7,
  targets: [{ typeId: 587, typeName: 'Rifter', addedQuantity: 2, targetQuantity: 5 }],
}
