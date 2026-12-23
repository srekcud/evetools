import { groupChainNodes } from '@/components/group-industry/chainNodeGrouping'
import type { ChainNode } from '@/stores/group-industry/types'
import { chainNode } from '../../productionChainNodes'

const RIFTER_COMPONENT = {
  stage: 'component',
  typeId: 587,
  typeName: 'Rifter',
  activity: 'manufacturing',
  runs: 3,
  status: 'todo',
} as const

function rifter(id: string, overrides: Partial<ChainNode> = {}): ChainNode {
  return chainNode({ ...RIFTER_COMPONENT, id, ...overrides })
}

function idsOf(groups: ReturnType<typeof groupChainNodes>): string[][] {
  return groups.map(group => group.nodes.map(node => node.id))
}

describe('groupChainNodes', () => {
  it('returns no group for an empty list', () => {
    expect(groupChainNodes([])).toEqual([])
  })

  it('merges identical nodes whatever their status into one group counting each status', () => {
    const nodes = [
      rifter('copy-1'),
      rifter('copy-2', { status: 'active' }),
      rifter('copy-3'),
      rifter('copy-4'),
      rifter('copy-5', { status: 'active' }),
      rifter('copy-6'),
      rifter('copy-7'),
      rifter('copy-8'),
      rifter('copy-9'),
      rifter('copy-10', { status: 'active' }),
      rifter('copy-11'),
      rifter('copy-12'),
    ]

    const groups = groupChainNodes(nodes)

    expect(groups).toHaveLength(1)
    expect(groups[0].id).toBe('copy-1')
    expect(groups[0].nodes.map(node => node.id)).toEqual(nodes.map(node => node.id))
    expect(groups[0].statusCounts).toEqual([{ status: 'todo', count: 9 }, { status: 'active', count: 3 }])
  })

  it('sorts the status counts by decreasing count then by chain status order, with no status at zero', () => {
    const groups = groupChainNodes([
      rifter('a', { status: 'unknown' }),
      rifter('b', { status: 'blocked' }),
      rifter('c', { status: 'todo' }),
      rifter('d', { status: 'blocked' }),
      rifter('e', { status: 'active' }),
      rifter('f', { status: 'blocked' }),
      rifter('g', { status: 'done' }),
    ])

    expect(groups[0].statusCounts).toEqual([
      { status: 'blocked', count: 3 },
      { status: 'done', count: 1 },
      { status: 'active', count: 1 },
      { status: 'todo', count: 1 },
      { status: 'unknown', count: 1 },
    ])
  })

  it('keeps apart nodes that differ by stage, type, type name, activity or runs', () => {
    const differences: Record<string, Partial<ChainNode>> = {
      stage: { stage: 'product' },
      typeId: { typeId: 603 },
      typeName: { typeName: 'Merlin' },
      activity: { activity: 'reaction' },
      runs: { runs: 4 },
    }

    for (const [field, difference] of Object.entries(differences)) {
      const groups = groupChainNodes([rifter('first'), rifter('second', difference), rifter('third')])
      expect(idsOf(groups), field).toEqual([['first', 'third'], ['second']])
    }
  })

  it('merges two nodes with null runs or with no type at all but never a null with a value', () => {
    const untyped = { typeId: null, typeName: null }
    const groups = groupChainNodes([
      rifter('with-runs'),
      rifter('no-runs-1', { runs: null }),
      rifter('no-runs-2', { runs: null }),
      rifter('untyped-1', untyped),
      rifter('named-merlin', { typeId: null, typeName: 'Merlin' }),
      rifter('untyped-2', untyped),
      rifter('named-punisher', { typeId: null, typeName: 'Punisher' }),
    ])

    expect(idsOf(groups)).toEqual([['with-runs'], ['no-runs-1', 'no-runs-2'], ['untyped-1', 'untyped-2'], ['named-merlin'], ['named-punisher']])
  })

  it('does not merge nodes whose fields only collide once flattened', () => {
    const groups = groupChainNodes([
      rifter('flat-1', { typeId: 603, typeName: '3X' }),
      rifter('flat-2', { typeId: 60, typeName: '33X' }),
      rifter('empty-name', { typeId: null, typeName: '' }),
      rifter('null-name', { typeId: null, typeName: null }),
      rifter('zero-runs', { runs: 0 }),
      rifter('null-runs', { runs: null }),
    ])

    expect(idsOf(groups)).toEqual([['flat-1'], ['flat-2'], ['empty-name'], ['null-name'], ['zero-runs'], ['null-runs']])
  })

  it('never merges two sale nodes with identical fields', () => {
    const sale = { stage: 'sale', typeId: null, typeName: null, activity: null, runs: null, status: 'active' } as const

    expect(idsOf(groupChainNodes([chainNode({ ...sale, id: 'sale-1' }), chainNode({ ...sale, id: 'sale-2' })]))).toEqual([['sale-1'], ['sale-2']])
  })

  it('orders the groups by first appearance and gives a lone node a group of one', () => {
    const groups = groupChainNodes([
      rifter('rifter-1'),
      rifter('merlin', { typeId: 603, typeName: 'Merlin', status: 'blocked' }),
      rifter('rifter-2'),
    ])

    expect(groups.map(group => group.id)).toEqual(['rifter-1', 'merlin'])
    expect(groups[1].nodes).toHaveLength(1)
    expect(groups[1].statusCounts).toEqual([{ status: 'blocked', count: 1 }])
  })

  it('leaves the input list and its nodes untouched', () => {
    const nodes = [rifter('copy-1'), rifter('copy-2', { status: 'done' })]
    const before = JSON.stringify(nodes)
    Object.freeze(nodes)
    nodes.forEach(node => Object.freeze(node))

    groupChainNodes(nodes)

    expect(JSON.stringify(nodes)).toBe(before)
    expect(nodes.map(node => node.id)).toEqual(['copy-1', 'copy-2'])
  })
})
