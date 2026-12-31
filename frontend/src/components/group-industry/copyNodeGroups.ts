import type { ChainNode } from '@/stores/group-industry/types'

export interface CollapsedChainNode {
  node: ChainNode
  copyCount: number
  totalCopySeconds: number | null
  memberIds: string[]
}

function isCopyStep(node: ChainNode): boolean {
  return node.stage === 'blueprint' && node.activity === 'copy'
}

function identicalCopyKey(node: ChainNode): string {
  return JSON.stringify([
    node.typeId,
    node.parentId,
    node.level,
    node.runs,
    node.status,
    node.plannedStructure?.name ?? null,
    node.plannedStructure?.status ?? null,
    node.plannedCopyDuration?.seconds ?? null,
    node.plannedCopyDuration?.missingData.map(missing => [missing.reason, missing.typeId]) ?? [],
  ])
}

function totalCopySecondsOf(node: ChainNode, copyCount: number): number | null {
  const seconds = node.plannedCopyDuration?.seconds ?? null
  return seconds === null || copyCount < 2 ? null : seconds * copyCount
}

export function collapseIdenticalCopyNodes(nodes: ChainNode[]): CollapsedChainNode[] {
  const collapsed: CollapsedChainNode[] = []
  const collapsedCopyByKey = new Map<string, CollapsedChainNode>()
  for (const node of nodes) {
    if (!isCopyStep(node)) {
      collapsed.push({ node, copyCount: 1, totalCopySeconds: null, memberIds: [node.id] })
      continue
    }
    const key = identicalCopyKey(node)
    const existing = collapsedCopyByKey.get(key)
    if (existing === undefined) {
      const created = { node, copyCount: 1, totalCopySeconds: null, memberIds: [node.id] }
      collapsedCopyByKey.set(key, created)
      collapsed.push(created)
      continue
    }
    existing.copyCount += 1
    existing.memberIds.push(node.id)
    existing.totalCopySeconds = totalCopySecondsOf(existing.node, existing.copyCount)
  }
  return collapsed
}
