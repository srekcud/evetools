import type { ChainNode, ChainStatus } from '@/stores/group-industry/types'

export interface ChainNodeGroup {
  id: string
  nodes: ChainNode[]
  statusCounts: { status: ChainStatus; count: number }[]
}

export function groupChainNodes(nodes: ChainNode[]): ChainNodeGroup[] {
  return nodes.map(node => ({ id: node.id, nodes: [node], statusCounts: [] }))
}
