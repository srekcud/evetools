import { collapseIdenticalCopyNodes } from '@/components/group-industry/copyNodeGroups'
import type { ChainNode } from '@/stores/group-industry/types'
import { chainNode } from '../../productionChainNodes'

const FENRIR_COPY = {
  stage: 'blueprint',
  activity: 'copy',
  typeId: 20_125,
  typeName: 'Fenrir Blueprint',
  parentId: 'invention-fenrir',
  level: 2,
  runs: 1,
  status: 'todo',
} as const

function fenrirCopy(id: string, overrides: Partial<ChainNode> = {}): ChainNode {
  return chainNode({ ...FENRIR_COPY, id, ...overrides })
}

function copyDuration(seconds: number | null): ChainNode['plannedCopyDuration'] {
  return { seconds, missingData: [], characterName: null }
}

function idsOf(collapsed: ReturnType<typeof collapseIdenticalCopyNodes>): string[] {
  return collapsed.map(entry => entry.node.id)
}

describe('collapseIdenticalCopyNodes', () => {
  it('returns nothing for an empty list', () => {
    expect(collapseIdenticalCopyNodes([])).toEqual([])
  })

  it('collapses identical copy steps into the first one carrying the count', () => {
    const collapsed = collapseIdenticalCopyNodes([fenrirCopy('copy-1'), fenrirCopy('copy-2'), fenrirCopy('copy-3')])

    expect(idsOf(collapsed)).toEqual(['copy-1'])
    expect(collapsed[0].copyCount).toBe(3)
  })

  it('lists every collapsed copy step as a member of the group', () => {
    const collapsed = collapseIdenticalCopyNodes([fenrirCopy('copy-1'), fenrirCopy('copy-2'), fenrirCopy('copy-3')])

    expect(collapsed[0].memberIds).toEqual(['copy-1', 'copy-2', 'copy-3'])
  })

  it('leaves a single copy step alone, without a total duration', () => {
    const collapsed = collapseIdenticalCopyNodes([fenrirCopy('copy-1', { plannedCopyDuration: copyDuration(600) })])

    expect(collapsed).toEqual([{ node: expect.objectContaining({ id: 'copy-1' }), copyCount: 1, totalCopySeconds: null, memberIds: ['copy-1'] }])
  })

  it('totals the planned duration of the collapsed copies', () => {
    const collapsed = collapseIdenticalCopyNodes([
      fenrirCopy('copy-1', { plannedCopyDuration: copyDuration(600) }),
      fenrirCopy('copy-2', { plannedCopyDuration: copyDuration(600) }),
    ])

    expect(collapsed[0].totalCopySeconds).toBe(1_200)
  })

  it('keeps the total unknown when the planned duration is unknown, never zero', () => {
    const collapsed = collapseIdenticalCopyNodes([
      fenrirCopy('copy-1', { plannedCopyDuration: copyDuration(null) }),
      fenrirCopy('copy-2', { plannedCopyDuration: copyDuration(null) }),
    ])

    expect(collapsed.map(entry => [entry.copyCount, entry.totalCopySeconds])).toEqual([[2, null]])
  })

  it('never merges copy steps whose unknown duration has a different cause', () => {
    const unknownBecause = (reason: string) => ({ seconds: null, missingData: [{ reason, typeId: null }], characterName: null })

    const collapsed = collapseIdenticalCopyNodes([
      fenrirCopy('copy-1', { plannedCopyDuration: unknownBecause('copy_skills') }),
      fenrirCopy('copy-2', { plannedCopyDuration: unknownBecause('copy_base_time') }),
    ])

    expect(idsOf(collapsed)).toEqual(['copy-1', 'copy-2'])
  })

  it.each([
    ['status', { status: 'done' }],
    ['runs', { runs: 2 }],
    ['blueprint type', { typeId: 20_126 }],
    ['parent', { parentId: 'invention-other' }],
    ['level', { level: 3 }],
    ['planned structure name', { plannedStructure: { name: 'Sotiyo Gamma', status: 'assigned' } }],
    ['planned structure status', { plannedStructure: { name: null, status: 'best_configured' } }],
    ['planned copy duration', { plannedCopyDuration: copyDuration(900) }],
  ] satisfies [string, Partial<ChainNode>][])('never merges copy steps that differ by %s', (_difference, overrides) => {
    const collapsed = collapseIdenticalCopyNodes([fenrirCopy('copy-1'), fenrirCopy('copy-2', overrides)])

    expect(idsOf(collapsed)).toEqual(['copy-1', 'copy-2'])
    expect(collapsed.map(entry => entry.copyCount)).toEqual([1, 1])
  })

  it('merges copy steps with the same planned structure', () => {
    const plannedStructure = { name: 'Sotiyo Gamma', status: 'assigned' } as const

    const collapsed = collapseIdenticalCopyNodes([fenrirCopy('copy-1', { plannedStructure }), fenrirCopy('copy-2', { plannedStructure: { ...plannedStructure } })])

    expect(collapsed.map(entry => entry.copyCount)).toEqual([2])
  })

  it('never merges identical steps that are not copies', () => {
    const invention = (id: string) => chainNode({ ...FENRIR_COPY, id, activity: 'invention' })
    const manufacturing = (id: string) => chainNode({ ...FENRIR_COPY, id, stage: 'component', activity: 'manufacturing' })

    const collapsed = collapseIdenticalCopyNodes([invention('invention-1'), invention('invention-2'), manufacturing('build-1'), manufacturing('build-2')])

    expect(idsOf(collapsed)).toEqual(['invention-1', 'invention-2', 'build-1', 'build-2'])
  })

  it('keeps the position of the first copy step among the other steps', () => {
    const product = chainNode({ id: 'product', stage: 'product', activity: 'manufacturing', typeId: 1 })

    const collapsed = collapseIdenticalCopyNodes([fenrirCopy('copy-1'), product, fenrirCopy('copy-2')])

    expect(idsOf(collapsed)).toEqual(['copy-1', 'product'])
    expect(collapsed.map(entry => entry.copyCount)).toEqual([2, 1])
  })
})
