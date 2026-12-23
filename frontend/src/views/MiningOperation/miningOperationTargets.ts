import { moonChunkAnchorId } from '@/composables/useCorporationMiningExtractions'
import type { MiningOperation } from '@/stores/miningOperation'

export function operationDetailTarget(operation: MiningOperation) {
  return { name: 'mining-operation-detail', params: { id: operation.id } }
}

export function moonAnchorTarget(chunkId: string) {
  return { name: 'mining-moons', hash: `#${moonChunkAnchorId(chunkId)}` }
}

export function operationJoinTarget(joinCode: string) {
  return { name: 'mining-operation-join', params: { code: joinCode } }
}
