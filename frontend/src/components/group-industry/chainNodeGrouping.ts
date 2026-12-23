import type { ChainNode, ChainStatus } from '@/stores/group-industry/types'
import { CHAIN_STATUSES } from './chainStatus'

export interface ChainNodeGroup {
  id: string
  nodes: ChainNode[]
  statusCounts: { status: ChainStatus; count: number }[]
}

function groupingKey(node: ChainNode): string {
  if (node.stage === 'sale') return JSON.stringify([node.stage, node.id])
  return JSON.stringify([node.stage, node.typeId, node.typeName, node.activity, node.runs])
}

function statusCountsOf(nodes: ChainNode[]): ChainNodeGroup['statusCounts'] {
  return CHAIN_STATUSES
    .map(status => ({ status, count: nodes.filter(node => node.status === status).length }))
    .filter(entry => entry.count > 0)
    .sort((left, right) => right.count - left.count)
}

export function groupChainNodes(nodes: ChainNode[]): ChainNodeGroup[] {
  const nodesByKey = new Map<string, ChainNode[]>()
  for (const node of nodes) {
    const key = groupingKey(node)
    const sameKey = nodesByKey.get(key)
    if (sameKey === undefined) nodesByKey.set(key, [node])
    else sameKey.push(node)
  }
  return [...nodesByKey.values()].map(groupNodes => ({
    id: groupNodes[0].id,
    nodes: groupNodes,
    statusCounts: statusCountsOf(groupNodes),
  }))
}
